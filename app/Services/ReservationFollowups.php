<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationAttendanceReview;
use App\Models\ReservationCancellationRequest;
use App\Models\ReservationStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class ReservationFollowups
{
    public const MISSED = 'Missed appointment';

    public const OFFICE_CANCELLED = 'Cancelled by office';

    public const CLOSED_WITHOUT_RELEASE = 'Closed without release';

    /** A missed request can be reopened this many days after it was marked. */
    public const REOPEN_DAYS = 30;

    /** A cancellation request that ended because its reservation did, without an office decision. */
    public const REQUEST_CLOSED = 'closed';

    public function cancellationBlock(Reservation $reservation): ?string
    {
        if (! in_array($reservation->status, [ReservationStatus::UnderReview, ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)) {
            return 'Cancellation review is available only for requests currently being processed. Pending requests use Cancel Reservation.';
        }
        if ($reservation->payment()->exists()) {
            return 'A payment record exists. Contact the office for a separate financial review; cancellation cannot refund or overwrite payments.';
        }
        if ($reservation->arrival()->exists()) {
            return 'Arrival is already recorded. Contact the office for a separate transaction review.';
        }

        return null;
    }

    public function requestCancellation(User $resident, int $reservationId, string $reason): ReservationCancellationRequest
    {
        return DB::transaction(function () use ($resident, $reservationId, $reason) {
            app(AccountEligibility::class)->lock($resident, UserRole::Resident);
            $reservation = Reservation::where('user_id', $resident->id)->lockForUpdate()->findOrFail($reservationId);
            if ($reasonMessage = $this->cancellationBlock($reservation)) {
                $this->reject($reasonMessage);
            }
            if ($reservation->cancellationRequests()->pending()->exists()) {
                $this->reject('A cancellation request is already awaiting office review.');
            }
            $request = $reservation->cancellationRequests()->create([
                'open_reservation_id' => $reservation->id, 'requested_by' => $resident->id,
                'reason' => $reason, 'status' => 'pending', 'requested_at' => now('UTC'),
            ]);
            app(ReservationNotifications::class)->cancellationReview($reservation, $request);

            return $request;
        });
    }

    public function reviewCancellation(User $admin, int $reservationId, int $requestId, string $decision, string $message, string $expectedStatus): void
    {
        DB::transaction(function () use ($admin, $reservationId, $requestId, $decision, $message, $expectedStatus) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            $request = $reservation->cancellationRequests()->lockForUpdate()->findOrFail($requestId);
            if ($request->status !== 'pending') {
                $this->reject('This cancellation request has already been reviewed. Reload the reservation.');
            }
            if (! in_array($reservation->status, ReservationStatus::occupyingStatuses(), true)) {
                $this->reject('This reservation is already closed, so there is nothing left to decide.');
            }
            if (! in_array($decision, ['approved', 'declined'], true)) {
                $this->reject('Choose a valid cancellation decision.');
            }
            if ($reservation->status->value !== $expectedStatus) {
                $this->reject('The reservation status changed. Review the latest details before deciding.');
            }
            if ($decision === 'approved') {
                if ($reason = $this->cancellationBlock($reservation)) {
                    $this->reject($reason);
                }
                $this->cancel($admin, $reservation, $message, $message);
            }
            $request->update(['status' => $decision, 'open_reservation_id' => null,
                'reviewed_by' => $admin->id, 'decision_message' => $message, 'reviewed_at' => now('UTC')]);
            if ($decision === 'declined') {
                app(ReservationNotifications::class)->cancellationReview($reservation, $request);
            }
        });
    }

    public function attendanceBlock(Reservation $reservation): ?string
    {
        $end = $reservation->visit_ends_at;
        if (! $end || $end->greaterThanOrEqualTo(now('Asia/Manila'))) {
            return 'A preserved appointment must have ended before a missed appointment can be confirmed.';
        }
        if ($reservation->status !== ReservationStatus::ReadyForPickup) {
            return 'Only a Ready for Pickup reservation can be reviewed for missed pickup attendance.';
        }
        if (! $reservation->wasReadyByAppointmentEnd()) {
            return 'The document was not recorded as ready by the appointment end. Do not attribute the missed visit to the Resident.';
        }
        if ($reservation->arrival()->exists()) {
            return 'An arrival is already recorded.';
        }
        if ($reservation->attendanceReview()->exists()) {
            return 'A missed appointment review is already recorded.';
        }

        return null;
    }

    public function recordMissed(User $admin, int $reservationId, string $notes): ReservationAttendanceReview
    {
        return DB::transaction(function () use ($admin, $reservationId, $notes) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($reason = $this->attendanceBlock($reservation)) {
                $this->reject($reason);
            }

            return $reservation->attendanceReview()->create(['recorded_by' => $admin->id, 'notes' => $notes, 'recorded_at' => now('UTC')]);
        });
    }

    /** Why "Mark as missed" is unavailable, or null when the admin may record the missed visit and cancel. */
    public function markMissedBlock(Reservation $reservation): ?string
    {
        if ($reservation->status !== ReservationStatus::ReadyForPickup) {
            return 'Available only for a Ready for Pickup request.';
        }
        if (app(GeneratedReservationDocuments::class)->checkedIn($reservation)) {
            return 'Check-in is already recorded.';
        }
        $end = $reservation->visit_ends_at;
        if (! $end) {
            return 'This request has no preserved appointment.';
        }
        if ($end->greaterThanOrEqualTo(now('Asia/Manila'))) {
            return $reservation->hasOtherPickupDay() ? 'The resident will pick it up on '.$reservation->expected_date->format('F j, Y').'.' : 'Available after the appointment ends.';
        }
        if (! $reservation->wasReadyByAppointmentEnd()) {
            return 'It was not ready before the appointment ended.';
        }
        if ($reservation->payment()->exists()) {
            return 'A payment is recorded.';
        }

        return null;
    }

    /** Records the missed appointment (once) and cancels the request in one transaction. */
    public function markMissed(User $admin, int $reservationId, string $expectedStatus): void
    {
        DB::transaction(function () use ($admin, $reservationId, $expectedStatus) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($reservation->status->value !== $expectedStatus) {
                $this->reject('The request status changed. Reload the request.');
            }
            if ($reason = $this->markMissedBlock($reservation) ?? $this->cancellationBlock($reservation)) {
                $this->reject($reason);
            }
            if (! $reservation->attendanceReview()->exists()) {
                $reservation->attendanceReview()->create(['recorded_by' => $admin->id, 'notes' => self::MISSED, 'recorded_at' => now('UTC')]);
            }
            $this->closePendingCancellation($reservation, $admin, 'the appointment was recorded as missed');
            $this->cancel($admin, $reservation, self::MISSED, self::MISSED);
        });
    }

    /** Why "Cancel by office" is unavailable, or null when the admin may cancel this request. */
    public function officeCancelBlock(Reservation $reservation): ?string
    {
        if (! in_array($reservation->status, [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)) {
            return 'Available only for an Approved or Ready for Pickup request.';
        }
        if ($reservation->cancellationRequests()->pending()->exists()) {
            return 'The resident asked to cancel. Review that request instead.';
        }
        if (app(GeneratedReservationDocuments::class)->checkedIn($reservation)) {
            return 'Check-in is already recorded.';
        }
        if ($reservation->payment()->exists()) {
            return 'A payment is recorded.';
        }

        return null;
    }

    /** Admin-initiated cancellation with a reason shown to the resident. */
    public function officeCancel(User $admin, int $reservationId, string $reason, string $expectedStatus): void
    {
        DB::transaction(function () use ($admin, $reservationId, $reason, $expectedStatus) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($reservation->status->value !== $expectedStatus) {
                $this->reject('The request status changed. Reload the request.');
            }
            if ($block = $this->officeCancelBlock($reservation)) {
                $this->reject($block);
            }
            $this->cancel($admin, $reservation, self::OFFICE_CANCELLED, $reason);
        });
    }

    /** Why "Close without release" is unavailable, or null for an abandoned request that is already paid or checked in. */
    public function closeWithoutReleaseBlock(Reservation $reservation): ?string
    {
        if ($reservation->status !== ReservationStatus::ReadyForPickup) {
            return 'Available only for a Ready for Pickup request.';
        }
        if (! $reservation->payment()->exists() && ! app(GeneratedReservationDocuments::class)->checkedIn($reservation)) {
            return 'Only for a request that is already paid or checked in. Use Mark as missed or Cancel by office instead.';
        }

        return null;
    }

    /**
     * Ends an abandoned request that is paid or checked in. The payment and arrival stay exactly as recorded; the
     * Cancelled status frees the slot and denies the QR ticket, and a certificate that was not released becomes void.
     */
    public function closeWithoutRelease(User $admin, int $reservationId, string $reason, string $expectedStatus): void
    {
        DB::transaction(function () use ($admin, $reservationId, $reason, $expectedStatus) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($reservation->status->value !== $expectedStatus) {
                $this->reject('The request status changed. Reload the request.');
            }
            if ($block = $this->closeWithoutReleaseBlock($reservation)) {
                $this->reject($block);
            }
            $this->closePendingCancellation($reservation, $admin, 'the office closed the request without releasing the document');
            $this->cancel($admin, $reservation, self::CLOSED_WITHOUT_RELEASE, $reason);
        });
    }

    /** Why "Reopen request" is unavailable, or null. Only a missed pickup can be undone, for a limited time. */
    public function reopenBlock(Reservation $reservation): ?string
    {
        $missed = $reservation->missedPickup();

        return match (true) {
            $missed === null => 'Only a request that was marked as missed can be reopened.',
            $missed->changed_at->lessThan(now()->subDays(self::REOPEN_DAYS)) => 'A missed request can be reopened only within '.self::REOPEN_DAYS.' days.',
            default => null,
        };
    }

    /**
     * The office accepts a late pickup after "Mark as missed". The request is Ready for Pickup again, so its QR ticket and
     * conversation work again. The old session is over, so no slot is taken; a voided certificate is printed anew.
     */
    public function reopen(User $admin, int $reservationId, string $reason): void
    {
        DB::transaction(function () use ($admin, $reservationId, $reason) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($block = $this->reopenBlock($reservation)) {
                $this->reject($block);
            }
            $reservation->update(['status' => ReservationStatus::ReadyForPickup]);
            $history = $reservation->statusHistories()->create([
                'from_status' => ReservationStatus::Cancelled, 'to_status' => ReservationStatus::ReadyForPickup,
                'changed_by' => $admin->id, 'notes' => $reason, 'changed_at' => now('UTC'),
            ]);
            app(ReservationNotifications::class)->reopened($reservation, $history);
        });
    }

    /**
     * Ends the resident's open cancellation request together with the reservation, inside the caller's transaction, so
     * neither side keeps waiting for a decision that can no longer be made.
     */
    public function closePendingCancellation(Reservation $reservation, User $actor, string $because): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A cancellation request closes in the same transaction as its reservation.');
        }
        $reservation->cancellationRequests()->pending()->lockForUpdate()->get()
            ->each(fn (ReservationCancellationRequest $request) => $request->update(['status' => self::REQUEST_CLOSED, 'open_reservation_id' => null,
                'reviewed_by' => $actor->id, 'decision_message' => 'No decision was needed because '.$because.'.', 'reviewed_at' => now('UTC')]));
    }

    /**
     * "Close this day" cancels the booking with the office's reason. ClosedDayBookings locks the request, checks its records
     * and tells the resident once for all their cancelled bookings.
     */
    public function cancelForClosedDay(User $admin, Reservation $reservation, string $reason): void
    {
        $this->closePendingCancellation($reservation, $admin, 'the office closed on the day of the appointment');
        $this->recordCancellation($admin, $reservation, self::OFFICE_CANCELLED, $reason);
    }

    // Shared cancellation step: status, history and the existing "cancelled" notification, inside the caller's locked transaction.
    private function cancel(User $admin, Reservation $reservation, string $notes, string $residentMessage): void
    {
        $history = $this->recordCancellation($admin, $reservation, $notes, $residentMessage);
        app(ReservationNotifications::class)->record('cancelled', $reservation, $history);
    }

    private function recordCancellation(User $admin, Reservation $reservation, string $notes, string $residentMessage): ReservationStatusHistory
    {
        $previous = $reservation->status;
        $reservation->update(['status' => ReservationStatus::Cancelled]);
        app(CertificatePrints::class)->void($reservation, $admin, $notes === self::MISSED ? 'Missed pickup'
            : (in_array($notes, [self::OFFICE_CANCELLED, self::CLOSED_WITHOUT_RELEASE], true) ? $notes : 'Cancelled as the resident asked'));

        return $reservation->statusHistories()->create([
            'from_status' => $previous, 'to_status' => ReservationStatus::Cancelled,
            'changed_by' => $admin->id, 'notes' => $notes, 'resident_message' => $residentMessage, 'changed_at' => now('UTC'),
        ]);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['followup' => $message]);
    }
}
