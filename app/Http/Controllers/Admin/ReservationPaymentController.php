<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Http\Requests\Admin\VoidPaymentRequest;
use App\Models\Reservation;
use App\Services\ReservationPayments;
use Illuminate\Http\RedirectResponse;

/** Pag-record at pag-void ng bayad ng request. */
class ReservationPaymentController extends Controller
{
    /** Nire-record ang bayad galing sa fee snapshot ng request. */
    public function store(RecordPaymentRequest $request, Reservation $reservation, ReservationPayments $payments): RedirectResponse
    {
        $payments->record($reservation, $request->user());

        return to_route('admin.reservations.show', $reservation)->with('status', 'On-site payment recorded. Reservation status is unchanged.');
    }

    /** Vino-void ang maling bayad (kailangan ng password at reason). */
    public function void(VoidPaymentRequest $request, Reservation $reservation, ReservationPayments $payments): RedirectResponse
    {
        $payments->void($request->user(), $reservation->id, (int) $request->validated('payment_id'), $request->validated('void_reason'));

        return redirect(route('admin.reservations.show', $reservation).'#payment-heading')->with('status', 'The payment is void and in no total. Its record is kept.');
    }
}
