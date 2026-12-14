<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class GeneratedReservationDocuments
{
    public const UNAVAILABLE = 'This request has no saved personalized PDF. Review Reservation Details to generate a certificate when historical information is available. Blank copies are available separately in Services & Documents.';

    public const INVALID = 'The saved certificate is unavailable or invalid. Review this request with the administrator. Existing files will not be replaced automatically.';

    public const CLOSED = 'This request was closed without release. Its certificate cannot be printed or downloaded.';

    public const CHECKIN_REQUIRED = 'Record check-in first.';

    public const READY_REQUIRED = 'Available only when the reservation is Ready for Pickup.';

    /** The resident's arrival recorded by CheckInReservations. A verified scan alone is not a check-in. */
    public function checkedIn(Reservation $reservation): bool
    {
        return $reservation->arrival()->exists();
    }

    public const PAYMENT_REQUIRED = 'Record the payment first.';

    /**
     * Finalize (generate) is allowed only for a Ready for Pickup reservation with a recorded check-in and,
     * for a paid service, a recorded payment. Print and the admin print route use this same rule.
     */
    public function finalizeBlock(Reservation $reservation): ?string
    {
        if ($reservation->status !== ReservationStatus::ReadyForPickup) {
            return self::READY_REQUIRED;
        }
        if (! $this->checkedIn($reservation)) {
            return self::CHECKIN_REQUIRED;
        }
        $payments = app(ReservationPayments::class);

        return match ($payments->status($reservation)) {
            PaymentStatus::Unpaid => self::PAYMENT_REQUIRED,
            PaymentStatus::IntegrityIssue => $payments->completionBlockReason($reservation),
            PaymentStatus::Paid, PaymentStatus::NoPaymentRequired, PaymentStatus::FeeNotRecorded => null,
        } ?? $this->officialsBlock($reservation);
    }

    public const OFFICIALS_REQUIRED = 'Set the barangay officials in Settings first: ';

    /**
     * A certificate that prints an official's name cannot be finalized until Settings has that name.
     * A finalized certificate keeps its saved file, so printing it again is never blocked by this.
     */
    public function officialsBlock(Reservation $reservation): ?string
    {
        if ($reservation->document()->exists()) {
            return null;
        }
        $missing = app(DocumentSystemFields::class)->missingOfficials(app(ReservationDocumentPreview::class)->usedNames($reservation));

        return $missing === [] ? null : self::OFFICIALS_REQUIRED.implode(' and ', $missing).' name.';
    }

    /** True when $block is the missing-officials message, so pages can link to the Settings card. */
    public static function needsOfficials(?string $block): bool
    {
        return is_string($block) && str_starts_with($block, self::OFFICIALS_REQUIRED);
    }

    public const PRINT_REQUIRED = 'Print the certificate first.';

    /**
     * True when this request can produce a certificate: the same conditions behind "Preview & Finalize"
     * (a saved document configuration snapshot and buildable historical preview data). Legacy requests
     * whose source is missing cannot produce one and keep the old completion rule.
     */
    public function requiresCertificate(Reservation $reservation): bool
    {
        $snapshot = $reservation->document_template_snapshot;

        return is_array($snapshot) && is_int($snapshot['version'] ?? null) && $snapshot['version'] > 0
            && app(ReservationDocumentPreview::class)->data($reservation) !== null;
    }

    /** Completed waits for the finalized certificate when the request has one to produce. */
    public function completionBlock(Reservation $reservation): ?string
    {
        return ! $reservation->document()->exists() && $this->requiresCertificate($reservation) ? self::PRINT_REQUIRED : null;
    }

    /** Print additionally needs the finalized document. Viewing and downloading by an Admin are not gated. */
    public function printBlock(Reservation $reservation): ?string
    {
        return $this->finalizeBlock($reservation) ?? ($reservation->document()->exists() ? null : self::UNAVAILABLE);
    }

    /** Lightweight UI hint; bytes() remains authoritative on every private file request. */
    public function availability(Reservation $reservation): array
    {
        $reservation->loadMissing('document');
        $document = $reservation->document;
        $disk = Storage::disk('local');
        $available = $document && $document->reservation_id === $reservation->id
            && $document->mime_type === 'application/pdf' && $document->hasSafePath()
            && is_string($document->content_hash) && preg_match('/\A[0-9a-f]{64}\z/', $document->content_hash)
            && $document->file_size > 0 && $disk->exists($document->stored_path)
            && $disk->size($document->stored_path) === $document->file_size;

        $printBlock = $available ? $this->printBlock($reservation) : null;

        return ['available' => (bool) $available, 'can_print' => $available && $printBlock === null, 'print_block' => $printBlock,
            'message' => $available ? null : ($document ? self::INVALID : self::UNAVAILABLE)];
    }

    public function generate(Reservation $reservation, User $admin, ?string $previewToken = null): ReservationDocument
    {
        $path = null;
        try {
            return DB::transaction(function () use ($reservation, $admin, $previewToken, &$path) {
                $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                $service = Service::lockForUpdate()->findOrFail($reservation->service_id);
                $record = Reservation::lockForUpdate()->findOrFail($reservation->id);
                abort_if($this->finalizeBlock($record) !== null, 403);
                if ($record->document()->exists()) {
                    throw ValidationException::withMessages(['document' => 'A certificate has already been generated for this reservation. The historical document will not be overwritten.']);
                }
                $record->setRelation('service', $service);
                $data = app(ReservationDocumentPreview::class)->data($record);
                $snapshot = $record->document_template_snapshot;
                if (! $data || ! is_int($snapshot['version'] ?? null) || $snapshot['version'] < 1) {
                    throw ValidationException::withMessages(['document' => ReservationDocumentPreview::UNAVAILABLE]);
                }
                $disk = Storage::disk('local');
                $generatedAt = now('UTC');
                $bytes = app(CanonicalDocumentPreview::class)->reviewed($record, $admin, $previewToken, true,
                    finalizationDate: $generatedAt->copy()->timezone('Asia/Manila')->toDateString());
                $masterId = $data['source']['template_id'];
                $master = $service->documentTemplate;
                $masterId = $master?->id === $masterId && hash_equals($data['source']['revision'], $master->revision()) ? $masterId : null;
                $path = 'reservation-documents/'.$record->id.'/'.Str::random(40).'.pdf';
                if (! $disk->put($path, $bytes)) {
                    throw new \RuntimeException('Unable to save generated certificate.');
                }

                return $record->document()->create([
                    'service_document_template_id' => $masterId, 'template_revision' => $snapshot['source_revision'],
                    'template_version' => $snapshot['version'], 'template_filename' => $snapshot['source_filename'],
                    'original_filename' => 'Certificate-'.$record->id.'.pdf', 'stored_path' => $path,
                    'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'content_hash' => hash('sha256', $bytes),
                    'generated_by' => $admin->id, 'generated_at' => $generatedAt,
                ]);
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            if ($exception instanceof ValidationException || $exception instanceof HttpException) {
                throw $exception;
            }
            report($exception);
            throw ValidationException::withMessages(['document' => 'Certificate generation failed. The PDF may use unsupported features. No existing document was changed.']);
        }
    }

    public function bytes(Reservation $reservation): string
    {
        $reservation->unsetRelation('document');
        abort_unless($this->availability($reservation)['available'], 404);
        $document = $reservation->document;
        $disk = Storage::disk('local');
        $bytes = $disk->get($document->stored_path);
        abort_unless(strlen($bytes) === $document->file_size && hash_equals($document->content_hash, hash('sha256', $bytes)), 404);

        return $bytes;
    }
}
