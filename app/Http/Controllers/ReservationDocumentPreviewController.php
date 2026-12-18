<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Services\CanonicalDocumentPreview;
use App\Services\GeneratedReservationDocuments;
use App\Services\ReservationDocumentPreview;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/** Preview ng certificate bago i-finalize (may "PREVIEW ONLY" para sa resident). */
class ReservationDocumentPreviewController extends Controller
{
    private function reservation(Request $request, string $reservation): Reservation
    {
        return ($request->user()->role === UserRole::Admin ? Reservation::query() : $request->user()->reservations())
            ->whereKey($reservation)->firstOrFail();
    }

    /** Page ng preview. */
    public function show(Request $request, string $reservation, ReservationDocumentPreview $preview): Response
    {
        $record = $this->reservation($request, $reservation);
        $role = $request->user()->role === UserRole::Admin ? 'admin' : 'resident';
        $finalized = $record->document()->exists();
        if ($finalized && $role === 'admin') {
            return redirect()->route('admin.reservations.generated.show', $record);
        }
        $closed = $role === 'resident' ? $preview->residentBlock($record) : null;
        if ($closed !== null || $finalized) {
            // Hindi ipinapakita online ang finalized na certificate; sinasabi sa resident kung saan ito kukunin.
            return response()->view('reservations.document-preview', [
                'roleLabel' => 'Resident', 'navigation' => config('navigation.resident'), 'dashboardDate' => now('Asia/Manila'),
                'pageTitle' => 'Preview Document', 'pageHeading' => 'Preview Document', 'pageSection' => 'Reservation Details',
                'reservation' => $record, 'artifact' => null, 'previewError' => null, 'documentRole' => $role,
                'previewNotice' => $closed ?? ($record->status === ReservationStatus::Approved ? 'Your document is being prepared at the barangay office.' : 'Your certificate is ready. Collect it at the barangay office.'),
                'backUrl' => route('resident.reservations.show', $record),
            ], $closed !== null ? 403 : 200)->header('Cache-Control', 'private, no-store');
        }
        if ($request->isMethod('HEAD')) {
            return response('', 200, ['Cache-Control' => 'private, no-store']);
        }
        $artifact = null;
        $error = null;
        $status = 200;
        $headers = [];
        try {
            $artifact = app(CanonicalDocumentPreview::class)->create($record, $request->user());
        } catch (ValidationException $exception) {
            $error = collect($exception->errors())->flatten()->first();
        } catch (TooManyRequestsHttpException $exception) {
            $error = $exception->getMessage();
            $status = 429;
            $headers = $exception->getHeaders();
        }

        $finalizeBlock = $role === 'admin' ? app(GeneratedReservationDocuments::class)->finalizeBlock($record) : null;

        return response()->view('reservations.document-preview', [
            'roleLabel' => ucfirst($role), 'navigation' => config('navigation.'.$role), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Preview Document', 'pageHeading' => 'Preview Document', 'pageSection' => 'Reservation Details',
            'reservation' => $record, 'artifact' => $artifact, 'previewError' => $error, 'documentRole' => $role, 'backUrl' => route($role.'.reservations.show', $record),
            'finalizeBlock' => $finalizeBlock,
            'officialsUrl' => GeneratedReservationDocuments::needsOfficials($finalizeBlock) ? route('admin.settings.edit').'#barangay-officials' : null,
        ], $status, $headers)->header('Cache-Control', 'private, no-store');
    }

    /** PDF ng preview. */
    public function pdf(Request $request, string $reservation, ReservationDocumentPreview $preview): Response
    {
        $record = $this->reservation($request, $reservation);
        $closed = $request->user()->role !== UserRole::Admin ? $preview->residentBlock($record) : null;
        abort_if($closed !== null, 403, $closed ?? '');

        abort_unless(is_string($request->query('preview')), 410, CanonicalDocumentPreview::STALE);
        // Nawawala ang preview ng resident kapag na-finalize na ang certificate.
        abort_if($request->user()->role !== UserRole::Admin && $record->document()->exists(), 410, CanonicalDocumentPreview::STALE);
        try {
            // GET: ibinibigay ang PDF para i-review; HEAD: chine-check lang ang metadata nang walang nire-record.
            $bytes = app(CanonicalDocumentPreview::class)->reviewed(
                $record, $request->user(), $request->query('preview'), markReviewed: $request->isMethod('GET')
            );
        } catch (ValidationException) {
            abort(410, CanonicalDocumentPreview::STALE);
        }

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'; sandbox"]);
    }
}
