<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\Service;
use App\Models\User;
use App\Rules\OfficialDocumentTemplate;
use App\Support\CombinedPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CertificatePrintRenderer
{
    public const ERROR = 'The official certificate PDF is unavailable. Review or upload it in Edit Service.';

    public const OBSOLETE = 'This print link uses an older document source. Reopen Reservation Details and use the current certificate action.';

    private ?array $sourceSnapshot = null;

    public function generatedTicket(Reservation $reservation, User $admin): string
    {
        abort_if(app(GeneratedReservationDocuments::class)->printBlock($reservation) !== null, 403);
        $pdf = app(GeneratedReservationDocuments::class)->bytes($reservation);
        $token = Str::random(40);
        $document = $reservation->document()->firstOrFail();
        try {
            $saved = Cache::put('certificate-print:'.$token, [
                'owner' => $admin->id, 'pdf' => base64_encode($pdf), 'service' => $reservation->service->name,
                'service_id' => $reservation->service_id, 'reservation_id' => $reservation->id,
                'generated_id' => $document->id, 'source_hash' => hash('sha256', $pdf),
            ], now()->addMinutes(10));
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['document' => GeneratedReservationDocuments::INVALID]);
        }
        if (! $saved) {
            $this->fail();
        }

        return $token;
    }

    /**
     * One ticket for several finished certificates. Only their ids and hashes are kept; the files are read again when
     * the PDF is opened.
     *
     * @param  Collection<int, ReservationDocument>  $documents
     */
    public function batchTicket(Collection $documents, User $admin, string $title): string
    {
        $token = Str::random(40);
        $saved = Cache::put('certificate-print:'.$token, ['owner' => $admin->id, 'service' => $title, 'service_id' => null, 'reservation_id' => null,
            'batch' => $documents->map(fn (ReservationDocument $document) => ['reservation' => $document->reservation_id, 'document' => $document->id,
                'hash' => $document->content_hash])->values()->all()], now()->addMinutes(30));
        if (! $saved) {
            $this->fail();
        }

        return $token;
    }

    public function service(Service $service): string
    {
        $template = $service->documentTemplate()->first();
        if (! $template || $template->mime_type !== 'application/pdf' || ! preg_match('#^service-document-templates/'.$service->id.'/[A-Za-z0-9]{40}\.pdf$#D', $template->stored_path)) {
            $this->fail();
        }

        return $this->render($template->stored_path);
    }

    private function render(string $path): string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            $this->fail();
        }
        $source = new UploadedFile($disk->path($path), 'certificate.pdf', null, null, true);
        if (Validator::make(['file' => $source], ['file' => ['file', 'max:10240', new OfficialDocumentTemplate]])->fails()) {
            $this->fail();
        }
        $bytes = $disk->get($path);
        $this->sourceSnapshot = ['path' => $path, 'hash' => hash('sha256', $bytes)];

        return $bytes;
    }

    public function ticket(string $pdf, User $admin, Service $service, ?int $reservationId = null): string
    {
        // Retain the old argument only to reject callers attempting reservation/master issuance.
        abort_if($reservationId !== null, 410, self::OBSOLETE);
        $token = Str::random(40);
        $source = $service->documentTemplate()->firstOrFail();
        if ($this->sourceSnapshot === null || $source->stored_path !== $this->sourceSnapshot['path']
            || ! Storage::disk('local')->exists($source->stored_path)
            || ! hash_equals($this->sourceSnapshot['hash'], hash_file('sha256', Storage::disk('local')->path($source->stored_path)))) {
            $this->fail();
        }
        try {
            $saved = Cache::put('certificate-print:'.$token, ['owner' => $admin->id, 'pdf' => base64_encode($pdf), 'service' => $service->name, 'service_id' => $service->id, 'reservation_id' => $reservationId,
                'source_path' => $source->stored_path,
                'source_hash' => $this->sourceSnapshot['hash']], now()->addMinutes(10));
        } catch (Throwable $exception) {
            report($exception);
            $this->fail();
        }
        if (! $saved) {
            $this->fail();
        }

        return $token;
    }

    public function artifact(string $token, User $admin, bool $withPdf = true): array
    {
        $artifact = Cache::get('certificate-print:'.$token);
        abort_unless(is_array($artifact) && $artifact['owner'] === $admin->id, 404);
        if (isset($artifact['batch'])) {
            return [...$artifact, 'pdf' => $withPdf ? $this->batch($artifact['batch']) : null];
        }
        if (isset($artifact['generated_id'])) {
            $reservation = Reservation::find($artifact['reservation_id']);
            // The print page re-checks the gate: a token issued earlier cannot outlive the print rules.
            abort_unless($reservation && $reservation->service_id === $artifact['service_id']
                && app(GeneratedReservationDocuments::class)->printBlock($reservation) === null
                && $reservation->document?->id === $artifact['generated_id'], 404);
            $bytes = app(GeneratedReservationDocuments::class)->bytes($reservation);
            abort_unless(hash_equals($artifact['source_hash'], hash('sha256', $bytes)), 404);
            $artifact['pdf'] = $bytes;

            return $artifact;
        }
        // Old cached master tokens must never be retargeted to a reservation's new certificate.
        abort_if(($artifact['reservation_id'] ?? null) !== null, 410, self::OBSOLETE);
        $source = Service::find($artifact['service_id'])?->documentTemplate;
        $disk = Storage::disk('local');
        abort_unless($source && $source->mime_type === 'application/pdf'
            && preg_match('#^service-document-templates/'.$artifact['service_id'].'/[A-Za-z0-9]{40}\.pdf$#D', $source->stored_path)
            && $source->stored_path === $artifact['source_path'] && $disk->exists($source->stored_path)
            && hash_equals($artifact['source_hash'], hash_file('sha256', $disk->path($source->stored_path))), 404);
        $artifact['pdf'] = base64_decode($artifact['pdf'], true);

        return $artifact;
    }

    /** A certificate that was voided or locked after the ticket was made is left out. */
    private function batch(array $entries): string
    {
        $certificates = app(GeneratedReservationDocuments::class);
        $reservations = Reservation::whereKey(array_column($entries, 'reservation'))->with('document')->get()->keyBy('id');
        $files = [];
        foreach ($entries as $entry) {
            $reservation = $reservations[$entry['reservation']] ?? null;
            if ($reservation?->document?->id === $entry['document'] && $certificates->printBlock($reservation) === null) {
                $bytes = $certificates->bytes($reservation);
                abort_unless(hash_equals((string) $entry['hash'], hash('sha256', $bytes)), 404);
                $files[] = $bytes;
            }
        }
        abort_if($files === [], 404);

        return CombinedPdf::merge($files);
    }

    private function fail(): never
    {
        throw ValidationException::withMessages(['document' => self::ERROR]);
    }
}
