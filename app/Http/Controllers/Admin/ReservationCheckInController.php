<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\CheckInReservations;
use App\Services\IotVerificationEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Pag-record ng check-in (pagdating ng resident). */
class ReservationCheckInController extends Controller
{
    /** Nire-record ang check-in ng request pagkatapos ng confirmation. */
    public function store(Request $request, Reservation $reservation, CheckInReservations $checkins): RedirectResponse
    {
        // Para lang maipakita ng scanner ang resulta ang iot_event; wala itong ibinibigay na permiso.
        $rules = ['confirm_checkin' => ['required', 'accepted'], 'iot_event' => ['sometimes', 'nullable', 'uuid']];
        foreach (['checked_in_at', 'checked_in_by', 'resident_id', 'reservation_id', 'status', 'qr_used', 'payment_status', 'source', 'verified_at', 'verified_by', 'verification_result'] as $field) {
            $rules[$field] = ['prohibited'];
        }
        $request->validate($rules);
        $log = $checkins->record($reservation, $request->user(), $request->session()->get(CheckInReservations::SESSION_KEY));
        if (is_string($request->input('iot_event'))) {
            app(IotVerificationEvents::class)->recorded($request->input('iot_event'), hash('sha256', $request->session()->getId()));
        }

        // Isang beses na flag para sa check-in sound sa susunod na page (hindi umuulit kapag ni-refresh).
        if ($log->wasRecentlyCreated) {
            $request->session()->flash('checkin_recorded', true);
        }

        return to_route('admin.reservations.show', $reservation)->with('status', $log->wasRecentlyCreated
            ? 'Checked In. Reservation status, payment and QR usage remain unchanged.' : 'Already checked in. The original arrival record is unchanged.');
    }
}
