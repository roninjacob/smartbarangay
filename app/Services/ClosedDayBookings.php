<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What happens to the bookings of a day the office closes: every active one is cancelled by the office and each resident
 * is told once. A request with a payment or check-in, or whose session is already over, stays as it is for the admin to
 * handle. A resident who picks the document up on another day is not affected. A printed certificate becomes void.
 */
class ClosedDayBookings
{
    /** The shortest reason residents get when their appointment is cancelled. */
    public const MIN_REASON = 10;

    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ReservationFollowups $followups,
        private readonly ReservationNotifications $notifications, private readonly ScheduleChangeNotices $notices) {}

    /**
     * The bookings that will be cancelled and the ones that stay, each with the reason it stays. Changes nothing.
     *
     * @param  Collection<int, Reservation>  $bookings
     * @return array{cancel: SupportCollection<int, Reservation>, keep: SupportCollection<int, array{reservation: Reservation, why: string}>}
     */
    public function plan(Collection $bookings): array
    {
        return $this->split(Reservation::withClosedDayRecords()->whereKey($bookings->modelKeys())->get());
    }

    /**
     * Cancels the bookings inside the caller's transaction. The caller holds the locks of their sessions; the requests and
     * their payments and check-ins are read again with a lock, so one recorded a moment ago is respected.
     *
     * @param  Collection<int, Reservation>  $bookings
     * @param  array<string, string>  $reasons  Y-m-d => why the office is closed
     * @return array{cancelled: list<int>, kept: list<int>, notified: int}
     */
    public function cancel(User $admin, Collection $bookings, array $reasons): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A closed day cancels its bookings in the same transaction.');
        }
        if ($bookings->isEmpty()) {
            return ['cancelled' => [], 'kept' => [], 'notified' => 0];
        }
        ['cancel' => $cancel, 'keep' => $keep] = $this->split(
            Reservation::withClosedDayRecords(lock: true)->whereKey($bookings->modelKeys())->lockForUpdate()->get());
        foreach ($cancel as $reservation) {
            $date = $reservation->schedule->date;
            $this->followups->cancelForClosedDay($admin, $reservation,
                'The barangay office is closed on '.$date->format('F j, Y').'. Reason: '.$reasons[$date->toDateString()]);
        }
        $notified = 0;
        foreach ($cancel->groupBy('user_id') as $requests) {
            $notified += (int) $this->notifications->closedDay($requests->values(), $reasons);
        }
        // Their appointment stays, but the office is closed, so they are told that the office will contact them.
        $this->notices->notify($keep->pluck('reservation')->filter(fn (Reservation $reservation) => $this->notices->applies($reservation)), true);

        return ['cancelled' => $cancel->pluck('id')->all(), 'kept' => $keep->pluck('reservation.id')->all(), 'notified' => $notified];
    }

    private function split(Collection $reservations): array
    {
        $now = $this->availability->now();
        $rows = $reservations->toBase()->reject(fn (Reservation $reservation) => $reservation->hasOtherPickupDay())
            ->sortBy(fn (Reservation $reservation) => $reservation->schedule->date->toDateString().' '.$reservation->schedule->start_time)
            ->map(fn (Reservation $reservation) => ['reservation' => $reservation, 'why' => $this->keptBecause($reservation, $now)]);
        [$keep, $cancel] = $rows->partition(fn (array $row) => $row['why'] !== null);

        return ['cancel' => $cancel->pluck('reservation')->values(), 'keep' => $keep->values()];
    }

    private function keptBecause(Reservation $reservation, CarbonInterface $now): ?string
    {
        return match (true) {
            $reservation->payment !== null => 'Payment recorded',
            $reservation->arrival !== null => 'Checked in',
            $reservation->schedule->endedBy($now) => 'Session already ended',
            default => null,
        };
    }
}
