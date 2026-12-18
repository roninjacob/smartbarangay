<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\CloseWithoutReleaseRequest;
use App\Http\Requests\Admin\OfficeCancelRequest;
use App\Http\Requests\Admin\ReopenReservationRequest;
use App\Http\Requests\Admin\ReturnForCorrectionRequest;
use App\Http\Requests\Admin\ReviewCancellationRequest;
use App\Models\Reservation;
use App\Services\PickupPlans;
use App\Services\ReopenRequests;
use App\Services\ReservationFollowups;
use App\Services\ResidentCorrections;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Follow-up actions ng request: cancellation, missed, reopen, ibalik para ayusin, pickup day at office cancel. */
class ReservationFollowupController extends Controller
{
    /** Humihingi ang resident na i-cancel ang request na hindi na Pending. */
    public function requestCancellation(Request $request, Reservation $reservation, ReservationFollowups $followups): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'confirm_request' => ['required', 'accepted']]);
        $followups->requestCancellation($request->user(), $reservation->id, $data['reason']);

        return to_route('resident.reservations.show', $reservation)->with('status', 'Cancellation requested. Wait for the office decision; your reservation is not cancelled yet.');
    }

    /** Ina-approve o tinatanggihan ni admin ang cancellation request. */
    public function reviewCancellation(ReviewCancellationRequest $request, Reservation $reservation, string $cancellation, ReservationFollowups $followups): RedirectResponse
    {
        $data = $request->validated();
        $followups->reviewCancellation($request->user(), $reservation->id, (int) $cancellation,
            $data['decision'], $data['decision_message'], $data['expected_status']);

        return to_route('admin.reservations.show', $reservation)->with('status', 'Cancellation decision recorded. Financial records, files and QR usage were not overwritten.');
    }

    /** Form ni admin bago i-mark na hindi dumating. */
    public function missed(Request $request, Reservation $reservation, ReservationFollowups $followups): RedirectResponse
    {
        $data = $request->validate(['notes' => ['required', 'string', 'max:1000'], 'confirm_missed' => ['required', 'accepted']]);
        $followups->recordMissed($request->user(), $reservation->id, $data['notes']);

        return to_route('admin.reservations.show', $reservation)->with('status', 'Missed appointment confirmed. Processing status, payment, QR and document remain unchanged.');
    }

    /** Minamarkahang hindi dumating at kina-cancel ang request. */
    public function markMissed(Request $request, Reservation $reservation, ReservationFollowups $followups): RedirectResponse
    {
        $data = $request->validate(['expected_status' => ['required', 'string'], 'confirm_mark_missed' => ['required', 'accepted']]);
        $followups->markMissed($request->user(), $reservation->id, $data['expected_status']);

        return to_route('admin.reservations.show', $reservation)->with('status', 'Marked as missed. The request is cancelled and the slot is free.');
    }

    /** Binubuksan ulit ang request na nagkamali ang office (may reason, hanggang 30 araw). */
    public function reopen(ReopenReservationRequest $request, Reservation $reservation, ReopenRequests $requests): RedirectResponse
    {
        $status = $requests->reopen($request->user(), $reservation->id, $request->validated('reopen_reason'), $request->validated('pickup_date'));

        return to_route('admin.reservations.show', $reservation)->with('status', 'Request reopened. It is '.$status->label().' again and the resident was notified.');
    }

    /** Ibinabalik sa Pending ang Under Review na request para ayusin ng resident. */
    public function returnForCorrection(ReturnForCorrectionRequest $request, Reservation $reservation, ResidentCorrections $corrections): RedirectResponse
    {
        $corrections->returnToResident($request->user(), $reservation->id, $request->validated('correction_message'), $request->validated('expected_status'));

        return to_route('admin.reservations.show', $reservation)->with('status', 'Returned to the resident. They were told what to correct and keep their schedule.');
    }

    /** Sine-save ni admin ang ibang araw ng pagkuha. */
    public function setPickupDay(Request $request, Reservation $reservation, PickupPlans $plans): RedirectResponse
    {
        $date = $request->validate(['office_pickup_date' => ['required', 'date_format:Y-m-d']], attributes: ['office_pickup_date' => 'pickup day'])['office_pickup_date'];
        $plans->setDay($request->user(), $reservation->id, $date);

        return to_route('admin.reservations.show', $reservation)->with('status', 'Pickup day saved and the resident was told: '.CarbonImmutable::parse($date)->format('F j, Y').'.');
    }

    /** Binabawi ng resident ang cancellation request niya. */
    public function withdrawCancellation(Request $request, int $reservation, ReservationFollowups $followups): RedirectResponse
    {
        $followups->withdrawCancellation($request->user(), $reservation);

        return to_route('resident.reservations.show', $reservation)->with('status', 'Your request continues. The office was told that you no longer want to cancel.');
    }

    /** Kina-cancel ng office ang request, may reason. */
    public function officeCancel(OfficeCancelRequest $request, Reservation $reservation, ReservationFollowups $followups): RedirectResponse
    {
        $data = $request->validated();
        $followups->officeCancel($request->user(), $reservation->id, trim($data['reason']), $data['expected_status']);

        return to_route('admin.reservations.show', $reservation)->with('status', 'Request cancelled by the office. The slot is free and the resident was notified.');
    }

    /** Isinasara ang Ready for Pickup na hindi naibigay ang document. */
    public function closeWithoutRelease(CloseWithoutReleaseRequest $request, Reservation $reservation, ReservationFollowups $followups): RedirectResponse
    {
        $data = $request->validated();
        $followups->closeWithoutRelease($request->user(), $reservation->id, $data['close_reason'], $data['expected_status']);

        return to_route('admin.reservations.show', $reservation)
            ->with('status', 'Request closed without release. The slot is free, the resident was notified and any payment record is unchanged.');
    }
}
