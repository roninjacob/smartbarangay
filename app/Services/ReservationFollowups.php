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

/** Follow-up actions ng request: cancellation request, missed, office cancel at close without release. */
class ReservationFollowups
{
    public const MISSED = 'Missed appointment';

    public const OFFICE_CANCELLED = 'Cancelled by office';

    public const CLOSED_WITHOUT_RELEASE = 'Closed without release';

    /** Status notes ng requests na ang office mismo ang tumapos. */
    public const OFFICE_ENDINGS = [self::MISSED, self::OFFICE_CANCELLED, self::CLOSED_WITHOUT_RELEASE];

    /** Cancellation request na natapos dahil natapos ang reservation, walang decision ng office. */
    public const REQUEST_CLOSED = 'closed';

    /** Binawi ng resident ang cancellation request bago nagdesisyon ang office. */
    public const REQUEST_WITHDRAWN = 'withdrawn';

    /** Kung bakit hindi puwedeng humingi ng cancel ang resident, o null. */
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

    /** Sine-save ang cancellation request ng resident habang naka-lock ang request. */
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

    /** "I still need this document": tuloy ang request na parang hindi humingi ng cancel ang resident. */
    public function withdrawCancellation(User $resident, int $reservationId): void
    {
        DB::transaction(function () use ($resident, $reservationId) {
            app(AccountEligibility::class)->lock($resident, UserRole::Resident);
            $reservation = Reservation::where('user_id', $resident->id)->lockForUpdate()->findOrFail($reservationId);
            $request = $reservation->cancellationRequests()->pending()->lockForUpdate()->first();
            if ($request === null || ! in_array($reservation->status, ReservationStatus::occupyingStatuses(), true)) {
                $this->reject('There is no cancellation request waiting for the office.');
            }
            $request->update(['status' => self::REQUEST_WITHDRAWN, 'open_reservation_id' => null,
                'decision_message' => 'The resident withdrew this request.', 'reviewed_at' => now('UTC')]);
            app(ReservationNotifications::class)->cancellationReview($reservation, $request);
        });
    }

    /** Ina-approve o tinatanggihan ni admin ang cancellation request. */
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

    /** Kung bakit hindi pa puwedeng i-record ang hindi pagdating, o null. */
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

    /** Nire-record ang review ng hindi pagdating. */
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

    /**
     * Kung bakit hindi puwede ang "Mark as missed", o null kapag puwedeng i-record ni admin ang hindi pagdating at
     * i-cancel.
     */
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

    /** Nire-record ang hindi pagdating (isang beses) at kina-cancel ang request sa iisang transaction. */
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

    /** Kung bakit hindi puwede ang "Cancel by office", o null kapag puwedeng i-cancel ni admin. */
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

    /** Cancel na galing kay admin, may reason na makikita ng resident. */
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

    /**
     * Kung bakit hindi puwede ang "Close without release", o null para sa iniwang request na may bayad o check-in na.
     */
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
     * Tinatapos ang iniwang request na may bayad o check-in. Hindi nagbabago ang bayad at pagdating; ang Cancelled na
     * status ang nagpapalaya sa slot at nagba-block sa QR ticket, at nagiging void ang hindi na-release na certificate.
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

    /**
     * Tinatapos din ang bukas na cancellation request kasabay ng reservation, sa transaction ng tumawag, para walang
     * naghihintay sa decision na hindi na mangyayari.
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
     * Kina-cancel ng "Close this day" ang booking gamit ang reason ng office. Ang ClosedDayBookings ang nagla-lock,
     * nagche-check at nagsasabi sa resident nang isang beses.
     */
    public function cancelForClosedDay(User $admin, Reservation $reservation, string $reason): void
    {
        $this->closePendingCancellation($reservation, $admin, 'the office closed on the day of the appointment');
        $this->recordCancellation($admin, $reservation, self::OFFICE_CANCELLED, $reason);
    }

    // Shared na cancel step: status, history at "cancelled" notification, sa naka-lock na transaction ng tumawag.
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
