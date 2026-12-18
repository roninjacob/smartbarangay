<?php

namespace App\View\Composers;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Services\ReservationFollowups;
use Illuminate\View\View;

/** Inihahanda ang panel ng appointment at cancellation follow-up (shared ng admin at resident pages). */
class ReservationFollowupsComposer
{
    public function __construct(private readonly ReservationFollowups $followups) {}

    /** Nilalagay sa view ang data ng follow-up panel. */
    public function compose(View $view): void
    {
        $data = $view->getData();
        $reservation = $data['reservation'];
        $isOffice = auth()->user()->role === UserRole::Admin;
        $cancellationBlock = $this->followups->cancellationBlock($reservation);
        $cancellationReviews = $reservation->cancellationRequests()->limit(10)->get();
        $pending = $cancellationReviews->firstWhere('status', 'pending');
        $isOpen = in_array($reservation->status, ReservationStatus::occupyingStatuses(), true);
        // Hindi kailanman nakikita ng residents ang note ng office.
        $attendanceReview = $reservation->attendanceReview()
            ->when(! $isOffice, fn ($query) => $query->select(['id', 'reservation_id', 'recorded_at']))->first();
        $hasArrival = $reservation->arrival()->exists();
        $appointmentEnd = $reservation->visit_ends_at;
        // Na-missed na minsan ang na-reopen na request, pero pumayag ang office na kunin ito nang late.
        $reopened = $attendanceReview !== null && $isOpen && $reservation->wasReopened();

        $view->with([
            'isOffice' => $isOffice,
            'cancellationBlock' => $cancellationBlock,
            'cancellationReviews' => $cancellationReviews,
            'openCancellation' => $isOpen ? $pending : null,
            // Records bago pa isinasara ang cancellation requests kasabay ng reservation.
            'lapsedCancellation' => ! $isOpen && $pending !== null,
            'readyLate' => $reservation->becameReadyAfterAppointment(),
            'attendanceReview' => $attendanceReview,
            'reopened' => $reopened,
            'hasArrival' => $hasArrival,
            'pastAppointment' => $appointmentEnd && $appointmentEnd->isPast(),
            'reviewBlock' => $isOffice ? $this->followups->attendanceBlock($reservation) : null,
            // Nakuwenta na ito ng Admin details page para sa "More actions".
            'markMissedBlock' => $isOffice ? (array_key_exists('markMissedBlock', $data) ? $data['markMissedBlock'] : $this->followups->markMissedBlock($reservation)) : null,
            'isCancelled' => $reservation->status === ReservationStatus::Cancelled,
        ]);
    }
}
