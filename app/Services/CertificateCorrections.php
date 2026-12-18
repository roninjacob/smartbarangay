<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use App\Support\ActivityEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Inaayos ng office ang details na nakaprint sa certificate, o pinapalitan ang certificate nang walang binago. Nagiging
 * void ang luma at sa parehong transaction ginagawa ang bago, kaya isa lang lagi ang valid. Hindi nagbabago ang status,
 * bayad, check-in at QR ticket, at walang bagong fee.
 */
class CertificateCorrections
{
    /** Puwedeng itama ang na-release na certificate hanggang ganitong bilang ng araw pagkatapos ng release. */
    public const DAYS = 30;

    public const CHANGED = 'This request was changed a moment ago. Check the details below and save again.';

    private ?string $newPath = null;

    public function __construct(private readonly SavedDocumentFields $fields, private readonly GeneratedReservationDocuments $certificates,
        private readonly CertificatePrints $prints, private readonly ActivityRecorder $activity, private readonly ReservationNotifications $notifications) {}

    /** Kung bakit hindi pa puwedeng itama ang details ngayon, o null. */
    public function block(Reservation $reservation): ?string
    {
        if (! in_array($reservation->status, [ReservationStatus::UnderReview, ReservationStatus::Approved, ReservationStatus::ReadyForPickup, ReservationStatus::Completed], true)) {
            return 'Details can be corrected from Under Review until '.self::DAYS.' days after release.';
        }
        if ($reservation->status === ReservationStatus::Completed) {
            if (! $reservation->releasedWithin(self::DAYS)) {
                return 'This document was released more than '.self::DAYS.' days ago. The resident can send a new request.';
            }
            if (! $reservation->document()->exists()) {
                return 'This request was completed without a saved certificate.';
            }
        }

        return $this->certificates->requiresCertificate($reservation) ? null : 'This request has no saved certificate layout, so it is corrected by hand.';
    }

    /** Kailangan ng existing na certificate para sa "Reprint without changes". */
    public function reprintBlock(Reservation $reservation): ?string
    {
        return $this->block($reservation) ?? ($reservation->document()->exists() ? null : 'There is no printed certificate to replace yet.');
    }

    /** @return bool true when a new certificate was made */
    public function correct(User $admin, Reservation $reservation, mixed $input, string $version, string $reason): bool
    {
        return $this->locked($admin, $reservation, function (User $admin, Reservation $record) use ($input, $version, $reason): bool {
            $this->refuse($this->block($record));
            if (! hash_equals($this->fields->version($record), $version)) {
                $this->refuse(self::CHANGED);
            }
            $changes = $this->fields->apply($record, $this->fields->validate($record, $input));
            if ($changes['new'] === []) {
                $this->refuse('Nothing was changed. To print the same details again, use “Reprint without changes”.');
            }
            $log = $this->activity->record(ActivityEvents::DETAILS_CORRECTED, $admin->id, $record->id,
                ['fields' => $changes['old']], ['fields' => $changes['new'], 'reason' => $reason]);
            $replaced = $record->document()->exists();
            if ($replaced) {
                $this->replace($record, $admin, 'Replaced by a corrected copy');
            }
            $this->notifications->detailsCorrected($record, $log, array_keys($changes['new']));

            return $replaced;
        });
    }

    /** Parehong details sa bagong certificate: nagpalit ng official, o sira ang file o papel. */
    public function reprint(User $admin, Reservation $reservation, string $reason): void
    {
        $this->locked($admin, $reservation, function (User $admin, Reservation $record) use ($reason): bool {
            $this->refuse($this->reprintBlock($record));
            $log = $this->activity->record(ActivityEvents::CERTIFICATE_REPLACED, $admin->id, $record->id, [], ['reason' => $reason]);
            $this->replace($record, $admin, 'Replaced by a new copy');
            if ($record->status === ReservationStatus::Completed) {
                $this->notifications->detailsCorrected($record, $log, []);
            }

            return true;
        });
    }

    private function replace(Reservation $record, User $admin, string $reason): void
    {
        $this->prints->void($record, $admin, $reason);
        $this->newPath = $this->certificates->reissue($record, $admin)->stored_path;
    }

    /**
     * Parehong lock order gaya ng paggawa ng certificate. Binubura ang bagong file kapag hindi natapos ang transaction.
     */
    private function locked(User $admin, Reservation $reservation, callable $work): bool
    {
        $this->newPath = null;
        try {
            return DB::transaction(function () use ($admin, $reservation, $work): bool {
                $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                Service::lockForUpdate()->findOrFail($reservation->service_id);

                return $work($admin, Reservation::lockForUpdate()->findOrFail($reservation->id));
            });
        } catch (Throwable $exception) {
            if ($this->newPath !== null) {
                Storage::disk('local')->delete($this->newPath);
            }
            throw $exception;
        }
    }

    private function refuse(?string $message): void
    {
        if ($message !== null) {
            throw ValidationException::withMessages(['correction' => $message]);
        }
    }
}
