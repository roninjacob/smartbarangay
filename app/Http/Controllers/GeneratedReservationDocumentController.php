<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Services\ActivityRecorder;
use App\Services\GeneratedReservationDocuments;
use App\Support\ActivityEvents;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GeneratedReservationDocumentController extends Controller
{
    public function store(Request $request, Reservation $reservation, GeneratedReservationDocuments $documents): Response
    {
        $request->validate(['preview_token' => ['nullable', 'string', 'size:40']]);
        $documents->generate($reservation, $request->user(), $request->input('preview_token'));

        return to_route('admin.reservations.show', $reservation)->with('status', 'Certificate generated. Printing does not change reservation status.');
    }

    private function reservation(Request $request, string $reservation): Reservation
    {
        // The finalized (stamped) certificate is released at the office only: residents, including the
        // owner, never receive it online. 404 matches the existing "not found" response and reveals nothing.
        abort_unless($request->user()->role === UserRole::Admin, 404);

        return Reservation::query()->whereKey($reservation)->firstOrFail();
    }

    public function show(Request $request, string $reservation, GeneratedReservationDocuments $documents): Response
    {
        $record = $this->reservation($request, $reservation);
        $documents->bytes($record);
        $role = $request->user()->role === UserRole::Admin ? 'admin' : 'resident';

        return response()->view('reservations.generated-document', [
            'roleLabel' => ucfirst($role), 'navigation' => config('navigation.'.$role), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Preview Generated Document', 'pageHeading' => 'Preview Generated Document', 'pageSection' => 'Reservation Details',
            'reservation' => $record, 'backUrl' => route($role.'.reservations.show', $record),
            'preview' => ['kind' => 'pdf', 'url' => route($role.'.reservations.generated.pdf', $record)],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function pdf(Request $request, string $reservation, GeneratedReservationDocuments $documents): Response
    {
        $record = $this->reservation($request, $reservation);

        return response($documents->bytes($record), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Certificate.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'; sandbox",
        ]);
    }

    public function download(Request $request, string $reservation, GeneratedReservationDocuments $documents, ActivityRecorder $activity): Response
    {
        $record = $this->reservation($request, $reservation);
        if ($record->releaseClosure() !== null) {
            return to_route('admin.reservations.show', $record)->withErrors(['document' => GeneratedReservationDocuments::CLOSED]);
        }
        $response = $this->pdf($request, $reservation, $documents);
        $response->headers->set('Content-Disposition', 'attachment; filename="Certificate.pdf"');
        $activity->record(ActivityEvents::CERTIFICATE_DOWNLOADED, $request->user()->id, (int) $reservation, [], ['reservation' => (int) $reservation]);

        return $response;
    }
}
