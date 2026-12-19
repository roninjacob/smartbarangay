<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Binubuksan ulit ang request na tinapos ng office nang mali o masyadong maaga. Ang missed o isinarang pickup ay
 * babalik sa Ready for Pickup at hindi kailangan ng slot. Ang na-reject ay babalik sa Under Review, at ang kina-cancel
 * ng office ay babalik sa dating status; parehong kailangan ng sariling session na hindi pa tapos, sarado o puno. Ang
 * kina-cancel ng resident ay mananatiling cancelled.
 */
class ReopenRequests
{
    public const DAYS = 30;

    private const WITHOUT_SLOT = [ReservationFollowups::MISSED, ReservationFollowups::CLOSED_WITHOUT_RELEASE];

    public function __construct(private readonly ScheduleAvailability $availability, private readonly PickupPlans $plans,
        private readonly ReservationNotifications $notifications) {}

    /** Status na babalikan ng request, o null kapag hindi ito tinapos ng office sa mga huling araw. */
    public function target(Reservation $reservation): ?ReservationStatus
    {
        $closure = $reservation->officeClosure();

        return match (true) {
            $closure === null, $closure->changed_at->lessThan(now()->subDays(self::DAYS)) => null,
            $reservation->status === ReservationStatus::Rejected => ReservationStatus::UnderReview,
            $this->skipsSlot($closure) => ReservationStatus::ReadyForPickup,
            in_array($closure->from_status, ReservationStatus::occupyingStatuses(), true) => $closure->from_status,
            default => null,
        };
    }

    /** Kung bakit hindi ito mabubuksan ulit ngayon, o null. */
    public function block(Reservation $reservation, ?Schedule $lockedSchedule = null): ?string
    {
        $target = $this->target($reservation);
        if ($target === null) {
            return 'Only a request that the office closed in the last '.self::DAYS.' days can be reopened.';
        }
        if (! $reservation->user->is_active) {
            return 'This resident\'s account is deactivated. Reactivate the account first.';
        }
        if ($other = $reservation->otherOpenRequestForSameService()) {
            return 'This resident already has another open request for the same document (request #'.$other->id.').';
        }

        if ($target === ReservationStatus::ReadyForPickup && ($reason = app(GeneratedReservationDocuments::class)->reopenPickupBlock($reservation))) {
            return $reason;
        }

        return $this->skipsSlot($reservation->officeClosure()) ? null : $this->sessionBlock($reservation, $lockedSchedule);
    }

    /**
     * Tapos na ang lumang session ng mga ito, kaya puwedeng mag-set ang office ng ibang pickup day kasabay ng reopen.
     */
    public function canSetPickupDay(Reservation $reservation): bool
    {
        $closure = $reservation->officeClosure();

        return $closure !== null && $this->skipsSlot($closure) && ! $reservation->arrival()->exists();
    }

    /** Binubuksan ulit ang request habang naka-lock, may reason, history at notification. */
    public function reopen(User $admin, int $reservationId, string $reason, ?string $pickupDay = null): ReservationStatus
    {
        $found = Reservation::findOrFail($reservationId, ['id', 'user_id', 'schedule_id']);

        return DB::transaction(function () use ($admin, $found, $reservationId, $reason, $pickupDay): ReservationStatus {
            $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            // Parehong order ng bagong booking (resident, schedule, request), para hindi sabay makuha ng dalawa ang
            // huling slot.
            User::whereKey($found->user_id)->lockForUpdate()->first(['id']);
            $schedule = Schedule::lockForUpdate()->find($found->schedule_id);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($block = $this->block($reservation, $schedule)) {
                $this->refuse($block);
            }
            if ($pickupDay !== null && ! $this->canSetPickupDay($reservation)) {
                $this->refuse('The resident keeps the booked appointment, so no pickup day is needed.');
            }
            $from = $reservation->status;
            $to = $this->target($reservation);
            $reservation->update(['status' => $to]);
            $history = $reservation->statusHistories()->create(['from_status' => $from, 'to_status' => $to,
                'changed_by' => $admin->id, 'notes' => $reason, 'changed_at' => now('UTC')]);
            if ($pickupDay !== null) {
                $this->plans->moveTo($reservation, $admin, $pickupDay);
            }
            $this->notifications->reopened($reservation, $history);

            return $to;
        });
    }

    private function skipsSlot(ReservationStatusHistory $closure): bool
    {
        return $closure->to_status === ReservationStatus::Cancelled && in_array($closure->notes, self::WITHOUT_SLOT, true);
    }

    private function sessionBlock(Reservation $reservation, ?Schedule $lockedSchedule): ?string
    {
        $schedule = $lockedSchedule ?? $reservation->schedule;
        $day = $schedule->date->format('F j, Y');
        $over = $schedule->endedBy($this->availability->now());
        if ($over && $reservation->hasOtherPickupDay() && $reservation->visit_ends_at->isFuture()) {
            return null;
        }

        return match (true) {
            $over => 'The session on '.$day.' is over. The resident can book again.',
            isset($this->availability->closedDates($schedule->date, $schedule->date, $lockedSchedule !== null)[$schedule->date->toDateString()]) => 'The office is closed on '.$day.'. The resident can book another day.',
            ! $schedule->is_active => 'The session on '.$day.' is turned off.',
            ($lockedSchedule ? $schedule->lockedOccupancy() : $schedule->occupiedReservations()->count()) >= $schedule->capacity => 'The session on '.$day.' is full now. The resident can book another day.',
            default => null,
        };
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['followup' => $message]);
    }
}
