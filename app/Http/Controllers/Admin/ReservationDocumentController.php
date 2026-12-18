<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\CertificatePrints;
use App\Services\GeneratedReservationDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Pag-print ng certificate ng isang request. */
class ReservationDocumentController extends Controller
{
    /** Ginagawa ang certificate kapag wala pa, nire-record ang print at binubuksan ang print view. */
    public function printNow(Request $request, Reservation $reservation, CertificatePrints $prints): RedirectResponse
    {
        try {
            return to_route('admin.certificates.print.show', $prints->printOne($reservation, $request->user()));
        } catch (ValidationException $exception) {
            return to_route('admin.reservations.show', $reservation)->withErrors($exception->errors());
        }
    }

    /** Binubuksan ulit sa print view ang existing na certificate. */
    public function print(Request $request, Reservation $reservation, CertificatePrints $prints): RedirectResponse
    {
        abort_if(app(GeneratedReservationDocuments::class)->finalizeBlock($reservation) !== null, 403);
        if (! $reservation->document()->exists()) {
            return to_route('admin.reservations.show', $reservation)->withErrors(['document' => GeneratedReservationDocuments::UNAVAILABLE]);
        }
        try {
            return to_route('admin.certificates.print.show', $prints->printOne($reservation, $request->user()));
        } catch (ValidationException) {
            return to_route('admin.reservations.show', $reservation)->withErrors(['document' => GeneratedReservationDocuments::INVALID]);
        }
    }
}
