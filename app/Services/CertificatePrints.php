<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\User;
use App\Support\ActivityEvents;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Printing and voiding certificates. The office prints whenever it wants (GeneratedReservationDocuments says what may
 * stop it). Every print is recorded; a certificate that was never released becomes void when its request ends.
 */
class CertificatePrints
{
    /** One combined PDF holds at most this many certificates and about this many bytes; the rest go in the next one. */
    public const BATCH = 50;

    public const BATCH_BYTES = 40 * 1024 * 1024;

    public const DESTROY_COPY = 'Write VOID on or shred the printed copy.';

    public function __construct(private readonly GeneratedReservationDocuments $certificates, private readonly CertificatePrintRenderer $renderer,
        private readonly PrintQueue $queue, private readonly ActivityRecorder $activity) {}

    /** Prepares the certificate when there is none yet, records the print and returns the print page token. */
    public function printOne(Reservation $reservation, User $admin): string
    {
        if ($block = $this->certificates->finalizeBlock($reservation)) {
            throw ValidationException::withMessages(['document' => $block]);
        }
        $this->certificates->ensure($reservation, $admin);
        $token = $this->renderer->generatedTicket($reservation, $admin);
        $this->record($reservation, $admin);

        return $token;
    }

    /**
     * Prints everything on the day's main list in one PDF. A certificate that cannot be prepared is left on the list.
     *
     * @return array{token: ?string, printed: int, problems: list<string>, left: int}
     */
    public function printAll(User $admin, CarbonInterface $day): array
    {
        $rows = $this->queue->day($day)->toPrint();
        $ready = collect();
        $problems = [];
        $bytes = 0;
        foreach ($rows as $row) {
            if ($ready->count() >= self::BATCH || ($bytes >= self::BATCH_BYTES)) {
                break;
            }
            $reservation = $row['reservation'];
            try {
                $document = $this->certificates->ensure($reservation, $admin);
                $this->certificates->bytes($reservation);
                $ready->push(['reservation' => $reservation, 'document' => $document]);
                $bytes += $document->file_size;
            } catch (ValidationException $exception) {
                $problems[] = 'Request #'.$reservation->id.': '.collect($exception->errors())->flatten()->first();
            } catch (HttpException) {
                $problems[] = 'Request #'.$reservation->id.': its details or certificate file changed. Open the request to check it.';
            }
        }
        if ($ready->isEmpty()) {
            return ['token' => null, 'printed' => 0, 'problems' => $problems, 'left' => 0];
        }
        $token = $this->renderer->batchTicket($ready->pluck('document'), $admin, 'Certificates for '.$day->format('F j, Y'));
        $ready->each(fn (array $row) => $this->record($row['reservation'], $admin));

        return ['token' => $token, 'printed' => $ready->count(), 'problems' => $problems, 'left' => $rows->count() - $ready->count() - count($problems)];
    }

    /** The first print sets the certificate's print time; every print is in the activity log. */
    private function record(Reservation $reservation, User $admin): void
    {
        DB::transaction(function () use ($reservation, $admin): void {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $document = $reservation->document()->lockForUpdate()->firstOrFail();
            $again = $document->printed_at !== null;
            if (! $again) {
                $document->forceFill(['printed_at' => now('UTC'), 'printed_by' => $admin->id])->save();
            }
            $this->activity->record(ActivityEvents::CERTIFICATE_PRINTED, $admin->id, $reservation->id, [], $again ? ['again' => true] : []);
        });
        $reservation->unsetRelation('document');
    }

    /** The request ended without a release: its certificate stays on record as void. Runs in the caller's transaction. */
    public function void(Reservation $reservation, User $admin, string $reason): ?ReservationDocument
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A certificate is voided in the same transaction that ends its request.');
        }
        $document = $reservation->document()->lockForUpdate()->first();
        if ($document === null) {
            return null;
        }
        $document->forceFill(['voided_at' => now('UTC'), 'voided_by' => $admin->id, 'void_reason' => mb_substr($reason, 0, 100)])->save();
        $reservation->unsetRelation('document');
        $this->activity->record(ActivityEvents::CERTIFICATE_VOIDED, $admin->id, $reservation->id, [], ['reason' => $reason]);

        return $document;
    }
}
