<?php

namespace App\Http\Controllers\Resident;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ShowsMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\FilterReservationsRequest;
use App\Models\Reservation;
use App\Services\NotificationStore;
use App\Services\PickupPlans;
use App\Services\ReservationFollowups;
use App\Services\ReservationPayments;
use App\Services\ResidentCorrections;
use App\Services\ScheduleChangeNotices;
use App\View\Presenters\PickupPlanPresenter;
use App\View\Presenters\ResidentRequestListPresenter;
use App\View\Presenters\ResidentRequestPresenter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** My Requests: isang listahan at isang details page para sa bawat request ng resident. */
class ReservationViewController extends Controller
{
    use ShowsMessages;

    /** Listahan ng requests na may filter chips. */
    public function index(FilterReservationsRequest $request): View
    {
        $filters = $request->validated();
        $view = $filters['view'] ?? '';
        $search = trim($filters['search'] ?? '');
        $reservations = $request->user()->reservations()->with(['service', 'schedule', 'messageThread' => fn ($thread) => $thread->withUnreadCount(UserRole::Resident)])
            ->inResidentView($view)
            ->withStatus($filters['status'] ?? null)
            ->searchServiceOrNumber($search)
            ->activeFirst()->newestFirst()->paginate(10)->withQueryString();

        return view('resident.reservations.index', [
            ...$this->shellData('My Requests'), 'reservations' => $reservations,
            'list' => new ResidentRequestListPresenter($reservations, Reservation::countsByStatus($request->user()->reservations()->getQuery()), $view, $search),
        ]);
    }

    /** Details ng isang request. */
    public function show(Request $request, string $reservation, NotificationStore $notices, PickupPlans $plans, ResidentCorrections $corrections): View
    {
        // Sa sariling requests lang hinahanap bago i-load ang iba. 404 kapag hindi kanya o wala.
        $ownedReservation = $request->user()->reservations()->whereKey($reservation)->firstOrFail();
        $ownedReservation->load(['service.serviceRequirements', 'schedule', 'attachments.requirementSnapshot', 'replacedAttachments.requirementSnapshot', 'requirementSnapshots', 'documentAnswers', 'document.generator', 'payment', 'qrTicket', 'arrival', 'user']);
        $histories = $ownedReservation->residentVisibleHistories($request->user())->paginate(10);
        // Nandito na lahat ng sinasabi ng notices na ito, kaya hindi na lalabas ulit bilang pop-up.
        $notices->acknowledge($request->user()->noticesAbout($ownedReservation->id));
        $paymentStatus = app(ReservationPayments::class)->status($ownedReservation);

        return view('resident.reservations.show', [
            ...$this->shellData('Request #'.$ownedReservation->id), 'reservation' => $ownedReservation,
            'scheduleNotice' => app(ScheduleChangeNotices::class)->notice($ownedReservation),
            'residencyRejectedOn' => $request->user()->residency_status === ResidencyStatus::Rejected && in_array($ownedReservation->status, ReservationStatus::occupyingStatuses(), true)
                ? $request->user()->residency_reviewed_at : null,
            'conversation' => $this->conversation($request->user(), $request->user(), $ownedReservation),
            'residentMessage' => $this->officeMessage($ownedReservation),
            'canEdit' => $corrections->editBlock($ownedReservation) === null,
            'paymentStatus' => $paymentStatus, 'histories' => $histories,
            'details' => new ResidentRequestPresenter($ownedReservation, $histories, $paymentStatus),
            'plan' => $this->pickupPlan($request, $ownedReservation, $plans),
        ]);
    }

    private function pickupPlan(Request $request, Reservation $reservation, PickupPlans $plans): PickupPlanPresenter
    {
        $canChooseDay = $plans->canChooseDay($reservation);

        return new PickupPlanPresenter($reservation, $plans->canAnswer($reservation), $canChooseDay,
            $canChooseDay ? $plans->days($reservation) : [], $plans->answersUntil($reservation), $request->string('coming')->value() ?: null);
    }

    /**
     * Message ng office para sa ibinalik o na-reject na request, at sa Cancelled kapag office ang nag-cancel o nagsara.
     */
    private function officeMessage(Reservation $reservation): ?string
    {
        if (! in_array($reservation->status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true)) {
            return $reservation->correctionMessage();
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
