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

/** Gumagawa ng print token at ng PDF na ipi-print ng print page. */
class CertificatePrintRenderer
{
    public const ERROR = 'The official certificate PDF is unavailable. Review or upload it in Edit Service.';

    public const OBSOLETE = 'This print link uses an older document source. Reopen Reservation Details and use the current certificate action.';

    private ?array $sourceSnapshot = null;

    /** Print token para sa certificate ng isang request. */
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
     * Isang ticket para sa ilang tapos na certificate. Ids at hashes lang ang naka-save; binabasa ulit ang files kapag
     * binuksan ang PDF.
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

    /** Print token para sa sample ng service. */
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

    /** Sine-save ang PDF sa cache at ibinibigay ang token. */
    public function ticket(string $pdf, User $admin, Service $service, ?int $reservationId = null): string
    {
        // Tinatanggap pa ang lumang argument para lang tanggihan ang tumatawag na gumagawa ng reservation/master
        // ticket.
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

    /** Kinukuha ang PDF at details gamit ang token, chine-check ulit ang may-ari at rules. */
    public function artifact(string $token, User $admin, bool $withPdf = true): array
    {
        $artifact = Cache::get('certificate-print:'.$token);
        abort_unless(is_array($artifact) && $artifact['owner'] === $admin->id, 404);
        if (isset($artifact['batch'])) {
            return [...$artifact, 'pdf' => $withPdf ? $this->batch($artifact['batch']) : null];
        }
        if (isset($artifact['generated_id'])) {
            $reservation = Reservation::find($artifact['reservation_id']);
            // Chine-check ulit ng print page ang rules: hindi puwedeng lumampas sa rules ang lumang token.
            abort_unless($reservation && $reservation->service_id === $artifact['service_id']
                && app(GeneratedReservationDocuments::class)->printBlock($reservation) === null
                && $reservation->document?->id === $artifact['generated_id'], 404);
            $bytes = app(GeneratedReservationDocuments::class)->bytes($reservation);
            abort_unless(hash_equals($artifact['source_hash'], hash('sha256', $bytes)), 404);
            $artifact['pdf'] = $bytes;

            return $artifact;
        }
        // Hindi puwedeng ilipat sa bagong certificate ng request ang lumang master tokens.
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

    /** Hindi kasama ang certificate na na-void o na-lock pagkatapos gawin ang ticket. */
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
