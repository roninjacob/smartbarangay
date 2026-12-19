<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\Service;
use App\Models\User;
use App\Support\PaymentFields;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Paggawa, pag-check at pagkuha ng final na certificate ng request. */
class GeneratedReservationDocuments
{
    public const UNAVAILABLE = 'This request has no saved personalized PDF. Review Reservation Details to generate a certificate when historical information is available. Blank copies are available separately in Services & Documents.';

    public const INVALID = 'The saved certificate is unavailable or invalid. Review this request with the administrator. Existing files will not be replaced automatically.';

    public const CLOSED = 'This request was closed without release. Its certificate cannot be printed or downloaded.';

    public const STATUS_REQUIRED = 'Available while the request is Approved or Ready for Pickup.';

    public const DETAILS_REQUIRED = 'A required file or answer is missing. Complete this request before printing.';

    public const PAY_FIRST = 'Pay first before printing is on for this resident. Record the payment first.';

    public const PRINTS_PAYMENT = 'This certificate prints payment details. Record the payment first.';

    public const OFFICIALS_REQUIRED = 'Set the barangay officials in Settings first: ';

    public const PRINT_REQUIRED = 'Print the certificate first.';

    public const PRINT_NEW_COPY = 'Print the new copy first. The earlier one is void.';

    /** Ang pagdating ng resident na naka-record sa CheckInReservations. Hindi pa check-in ang verified na scan lang. */
    public function checkedIn(Reservation $reservation): bool
    {
        return $reservation->arrival()->exists();
    }

    /**
     * Kung bakit hindi pa magagawa o mapi-print ang certificate, o null. Puwedeng mag-print ang office bago o
     * pagkatapos dumating ang resident; payment lock o kulang na details lang ang pumipigil. May sariling rules ang
     * release.
     */
    public function finalizeBlock(Reservation $reservation): ?string
    {
        if (! $reservation->status->canPrepareDocument() && ! $this->isCopyAfterRelease($reservation)) {
            return self::STATUS_REQUIRED;
        }

        return $this->paymentLock($reservation) ?? $this->detailsBlock($reservation) ?? $this->officialsBlock($reservation);
    }

    /** Puwedeng i-print ang naitamang kopya ng na-release na certificate habang puwede pa itong itama. */
    private function isCopyAfterRelease(Reservation $reservation): bool
    {
        return $reservation->status === ReservationStatus::Completed && $this->hasDocument($reservation)
            && $reservation->releasedWithin(CertificateCorrections::DAYS) && $reservation->hasCertificateReplacedAfterRelease();
    }

    /** Dalawang kaso na bayad muna: naka-on ang pay first ng resident, o may payment data ang certificate. */
    public function paymentLock(Reservation $reservation): ?string
    {
        $payments = app(ReservationPayments::class);
        $status = $payments->status($reservation);
        if (! in_array($status, [PaymentStatus::Unpaid, PaymentStatus::IntegrityIssue], true)) {
            return null;
        }
        $reservation->loadMissing(['user', 'documentAnswers']);
        $lock = match (true) {
            (bool) $reservation->user->pay_first_before_printing => self::PAY_FIRST,
            PaymentFields::usedIn($reservation->documentAnswers->pluck('field_snapshot')) => self::PRINTS_PAYMENT,
            default => null,
        };

        return $lock !== null && $status === PaymentStatus::IntegrityIssue ? $payments->completionBlockReason($reservation) : $lock;
    }

    /** Maagang napi-print ang Approved kapag kumpleto lahat ng file at sagot. Kumpleto na kapag Ready for Pickup. */
    private function detailsBlock(Reservation $reservation): ?string
    {
        if ($reservation->status !== ReservationStatus::Approved || $this->hasDocument($reservation)) {
            return null;
        }
        $reservation->loadMissing(['requirementSnapshots', 'attachments', 'documentAnswers']);
        $files = $reservation->attachments->pluck('reservation_requirement_id')->filter()->all();
        $missingFile = $reservation->requirementSnapshots->contains(fn ($requirement) => $requirement->is_required && ! in_array($requirement->id, $files, true));
        $missingAnswer = $reservation->documentAnswers->contains(fn ($answer) => ($answer->field_snapshot['source'] ?? null) === 'custom'
            && ($answer->field_snapshot['required'] ?? false) && blank($answer->answer));

        return $missingFile || $missingAnswer ? self::DETAILS_REQUIRED : null;
    }

    /**
     * Hindi mafi-finalize ang certificate na may pangalan ng official hangga't wala ito sa Settings. Naka-save na ang
     * file ng finalized, kaya hindi nito napipigilan ang pag-print ulit.
     */
    public function officialsBlock(Reservation $reservation): ?string
    {
        if ($this->hasDocument($reservation)) {
            return null;
        }
        $missing = app(DocumentSystemFields::class)->missingOfficials(app(ReservationDocumentPreview::class)->usedNames($reservation));

        return $missing === [] ? null : self::OFFICIALS_REQUIRED.implode(' and ', $missing).' name.';
    }

    private function hasDocument(Reservation $reservation): bool
    {
        return $reservation->relationLoaded('document') ? $reservation->document !== null : $reservation->document()->exists();
    }

    /** True kapag ang $block ay ang message ng kulang na officials, para may link sa Settings. */
    public static function needsOfficials(?string $block): bool
    {
        return is_string($block) && str_starts_with($block, self::OFFICIALS_REQUIRED);
    }

    /**
     * True kapag kaya ng request na gumawa ng certificate: parehong conditions ng "Preview & Finalize" (may naka-save
     * na setup at mabubuong preview data). Ang lumang request na walang source ay hindi makakagawa at lumang completion
     * rule ang gamit.
     */
    public function requiresCertificate(Reservation $reservation): bool
    {
        return $this->hasSavedLayout($reservation) && app(ReservationDocumentPreview::class)->data($reservation) !== null;
    }

    /** Ipinasa ang request na may layout ng certificate. Walang certificate na ipi-print ang iba. */
    public function hasSavedLayout(Reservation $reservation): bool
    {
        $version = $reservation->document_template_snapshot['version'] ?? null;

        return is_int($version) && $version > 0;
    }

    /** Manual requests have no layout. Pay-first requests need check-in before printing. */
    public function readyBlock(Reservation $reservation): ?string
    {
        if ($reason = $this->detailsBlock($reservation) ?? $this->officialsBlock($reservation)) {
            return $reason;
        }
        if ($this->hasDocument($reservation)) {
            return $this->printRecordBlock($reservation);
        }
        if (! $this->requiresCertificate($reservation)) {
            return $this->missingSourceBlock($reservation);
        }

        $lock = $this->paymentLock($reservation);

        return in_array($lock, [self::PAY_FIRST, self::PRINTS_PAYMENT], true) ? null : ($lock ?? self::PRINT_REQUIRED);
    }

    /** A missed pickup can require a new copy at the counter. The voided one stays void. */
    public function reopenPickupBlock(Reservation $reservation): ?string
    {
        if (! $this->hasPreservedSourceKey($reservation)) {
            return null;
        }
        if ($this->hasDocument($reservation)) {
            return app(CertificatePreparationState::class)->isPrepared($reservation) ? null : self::INVALID;
        }

        return $this->requiresCertificate($reservation) ? $this->officialsBlock($reservation) : $this->missingSourceBlock($reservation);
    }

    private function hasPreservedSourceKey(Reservation $reservation): bool
    {
        $snapshot = $reservation->document_template_snapshot;

        return is_array($snapshot) && array_key_exists('source', $snapshot);
    }

    // Older manual requests have no preserved source. A broken snapshot must not silently become manual.
    private function missingSourceBlock(Reservation $reservation): ?string
    {
        return $this->hasPreservedSourceKey($reservation)
            ? 'The saved certificate source or layout is unavailable. Restore the original before continuing.'
            : null;
    }

    private function printRecordBlock(Reservation $reservation): ?string
    {
        if ($this->hasPreservedSourceKey($reservation)) {
            if (! app(CertificatePreparationState::class)->isPrepared($reservation)) {
                return self::INVALID;
            }
            if (! $reservation->document->printed_at) {
                return $reservation->voidedDocuments()->exists() ? self::PRINT_NEW_COPY : self::PRINT_REQUIRED;
            }
        }

        return null;
    }

    /** Hinihintay ng Completed ang finalized na certificate kapag may gagawin ang request. */
    public function completionBlock(Reservation $reservation): ?string
    {
        if (! $this->hasDocument($reservation)) {
            return $this->requiresCertificate($reservation) ? self::PRINT_REQUIRED : $this->missingSourceBlock($reservation);
        }

        // Pagkatapos itama, void na ang na-print na papel, kaya kailangang i-print ang bago bago i-release.
        return $reservation->document->printed_at === null && $reservation->voidedDocuments()->exists()
            ? self::PRINT_NEW_COPY : $this->printRecordBlock($reservation);
    }

    /**
     * Kailangan din ng finalized na document para mag-print. Hindi hinaharangan ang pagtingin at pag-download ni admin.
     */
    public function printBlock(Reservation $reservation): ?string
    {
        return $this->finalizeBlock($reservation) ?? ($this->hasDocument($reservation) ? null : self::UNAVAILABLE);
    }

    /** Hint lang para sa UI; ang bytes() pa rin ang masusunod sa bawat private file request. */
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

    /** Sine-save ang mismong PDF na na-review ni admin sa preview page. */
    public function generate(Reservation $reservation, User $admin, ?string $previewToken = null): ReservationDocument
    {
        return $this->store($reservation, $admin, fn (Reservation $record, User $admin, string $issueDate) => app(CanonicalDocumentPreview::class)
            ->reviewed($record, $admin, $previewToken, true, finalizationDate: $issueDate));
    }

    /**
     * Inihahanda ang certificate para i-print nang walang preview step: parehong renderer at layout, at sa print page
     * ito nire-review ni admin. Kapag mayroon na, iyon na ang ibinabalik.
     */
    public function ensure(Reservation $reservation, User $admin): ReservationDocument
    {
        return $reservation->document()->first() ?? $this->store($reservation, $admin, $this->layoutPdf(...));
    }

    /**
     * Ang bagong certificate pagkatapos ma-void ang luma, sa transaction ng tumawag (ang CertificateCorrections ang
     * nagche-check ng iba).
     */
    public function reissue(Reservation $reservation, User $admin): ReservationDocument
    {
        if ($block = $this->paymentLock($reservation) ?? $this->officialsBlock($reservation->unsetRelation('document'))) {
            throw ValidationException::withMessages(['correction' => $block]);
        }

        return $this->store($reservation, $admin, $this->layoutPdf(...), reissue: true);
    }

    private function layoutPdf(Reservation $record, User $admin, string $issueDate, array $data): string
    {
        return app(FinalCertificatePdf::class)->render(Storage::disk('local')->path($data['source']['path']), $data['placements']);
    }

    /** @param  Closure(Reservation, User, string, array): string  $pdf */
    private function store(Reservation $reservation, User $admin, Closure $pdf, bool $reissue = false): ReservationDocument
    {
        $path = null;
        try {
            return DB::transaction(function () use ($reservation, $admin, $pdf, $reissue, &$path) {
                $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                $service = Service::lockForUpdate()->findOrFail($reservation->service_id);
                $record = Reservation::lockForUpdate()->findOrFail($reservation->id);
                abort_if(! $reissue && $this->finalizeBlock($record) !== null, 403);
                if ($record->document()->exists()) {
                    throw ValidationException::withMessages(['document' => 'A certificate has already been generated for this reservation. The historical document will not be overwritten.']);
                }
                $record->setRelation('service', $service);
                $generatedAt = now('UTC');
                $issueDate = $generatedAt->copy()->timezone('Asia/Manila')->toDateString();
                $data = app(ReservationDocumentPreview::class)->data($record, $issueDate, $admin);
                $snapshot = $record->document_template_snapshot;
                if (! $data || ! is_int($snapshot['version'] ?? null) || $snapshot['version'] < 1) {
                    throw ValidationException::withMessages(['document' => ReservationDocumentPreview::UNAVAILABLE]);
                }
                $disk = Storage::disk('local');
                $bytes = $pdf($record, $admin, $issueDate, $data);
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

    /** Binabasa ang PDF ng certificate galing private storage, chine-check muna ang path at hash. */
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
