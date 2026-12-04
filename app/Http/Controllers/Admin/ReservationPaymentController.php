<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Models\Reservation;
use App\Services\ReservationPayments;
use Illuminate\Http\RedirectResponse;

class ReservationPaymentController extends Controller
{
    public function store(RecordPaymentRequest $request, Reservation $reservation, ReservationPayments $payments): RedirectResponse
    {
        $payments->record($reservation, $request->user());

        return to_route('admin.reservations.show', $reservation)->with('status', 'On-site payment recorded. Reservation status is unchanged.');
    }
}
