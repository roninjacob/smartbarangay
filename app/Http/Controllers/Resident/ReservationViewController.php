<?php

namespace App\Http\Controllers\Resident;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\FilterReservationsRequest;
use App\Models\Reservation;
use App\Services\ReservationFollowups;
use App\Services\ReservationPayments;
use App\Services\ScheduleChangeNotices;
use App\View\Presenters\ResidentRequestListPresenter;
use App\View\Presenters\ResidentRequestPresenter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** My Requests (06D): one list and one details page for every request of the signed-in Resident. */
class ReservationViewController extends Controller
{
    public function index(FilterReservationsRequest $request): View
    {
        $filters = $request->validated();
        $view = $filters['view'] ?? '';
        $search = trim($filters['search'] ?? '');
        $reservations = $request->user()->reservations()->with(['service', 'schedule'])
            ->inResidentView($view)
            ->withStatus($filters['status'] ?? null)
            ->searchServiceOrNumber($search)
            ->activeFirst()->newestFirst()->paginate(10)->withQueryString();

        return view('resident.reservations.index', [
            ...$this->shellData('My Requests'), 'reservations' => $reservations,
            'list' => new ResidentRequestListPresenter($reservations, Reservation::countsByStatus($request->user()->reservations()->getQuery()), $view, $search),
        ]);
    }

    public function show(Request $request, string $reservation): View
    {
        // Scope the lookup before loading related information. Foreign and missing IDs both return 404.
        $ownedReservation = $request->user()->reservations()->whereKey($reservation)->firstOrFail();
        $ownedReservation->load(['service.serviceRequirements', 'schedule', 'attachments.requirementSnapshot', 'requirementSnapshots', 'documentAnswers', 'document.generator', 'payment', 'qrTicket']);
        $histories = $ownedReservation->residentVisibleHistories($request->user())->paginate(10);
        $paymentStatus = app(ReservationPayments::class)->status($ownedReservation);

        return view('resident.reservations.show', [
            ...$this->shellData('Request #'.$ownedReservation->id), 'reservation' => $ownedReservation,
            'scheduleNotice' => app(ScheduleChangeNotices::class)->notice($ownedReservation),
            'residentMessage' => $this->officeMessage($ownedReservation),
            'paymentStatus' => $paymentStatus, 'histories' => $histories,
            'details' => new ResidentRequestPresenter($ownedReservation, $histories, $paymentStatus,
                $ownedReservation->becameReadyAfterAppointment()),
        ]);
    }

    /** Office message for Rejected, and for Cancelled only when the office cancelled or closed it. */
    private function officeMessage(Reservation $reservation): ?string
    {
        if (! in_array($reservation->status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true)) {
            return null;
        }
        $latest = $reservation->latestHistoryTo($reservation->status, ['notes', 'resident_message']);
        if ($reservation->status === ReservationStatus::Cancelled && ! in_array($latest?->notes, [ReservationFollowups::OFFICE_CANCELLED, ReservationFollowups::CLOSED_WITHOUT_RELEASE], true)) {
            return null;
        }

        return $latest?->resident_message;
    }

    private function shellData(string $heading): array
    {
        return [
            'roleLabel' => 'Resident', 'navigation' => config('navigation.resident'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => $heading,
            'pageHeading' => $heading, 'pageSection' => 'My Requests',
        ];
    }
}
