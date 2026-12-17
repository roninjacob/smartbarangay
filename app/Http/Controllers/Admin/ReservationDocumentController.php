<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\CertificatePrints;
use App\Services\GeneratedReservationDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReservationDocumentController extends Controller
{
    /** Prepares the certificate when there is none yet, records the print and opens the print view. */
    public function printNow(Request $request, Reservation $reservation, CertificatePrints $prints): RedirectResponse
    {
        try {
            return to_route('admin.certificates.print.show', $prints->printOne($reservation, $request->user()));
        } catch (ValidationException $exception) {
            return to_route('admin.reservations.show', $reservation)->withErrors($exception->errors());
        }
    }

    /** Opens a certificate that already exists in the print view again. */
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
