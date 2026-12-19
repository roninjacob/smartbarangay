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
 * Ano ang nangyayari sa bookings kapag isinara ng office ang araw: kina-cancel ng office ang bawat active at
 * sinasabihan ang bawat resident nang isang beses. Naiiwan para kay admin ang request na may bayad o check-in, o tapos
 * na ang session. Hindi apektado ang kukuha sa ibang araw. Nagiging void ang na-print na certificate.
 */
class ClosedDayBookings
{
    /** Pinakamaikling reason na matatanggap ng residents kapag na-cancel ang appointment. */
    public const MIN_REASON = 10;

    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ReservationFollowups $followups,
        private readonly ReservationNotifications $notifications, private readonly ScheduleChangeNotices $notices) {}

    /**
     * Ang bookings na ma-cancel at ang mga maiiwan, kasama ang dahilan. Walang binabago.
     *
     * @param  Collection<int, Reservation>  $bookings
     * @return array{cancel: SupportCollection<int, Reservation>, keep: SupportCollection<int, array{reservation: Reservation, why: string}>}
     */
    public function plan(Collection $bookings): array
    {
        return $this->split(Reservation::withClosedDayRecords()->whereKey($bookings->modelKeys())->get());
    }

    public static function revision(array $plan): string
    {
        $cancel = $plan['cancel']->pluck('id')->sort()->values();
        $keep = $plan['keep']->pluck('why', 'reservation.id')->sortKeys();

        return $cancel->isEmpty() && $keep->isEmpty() ? '' : hash('sha256', json_encode([$cancel, $keep], JSON_THROW_ON_ERROR));
    }

    /**
     * Kina-cancel ang bookings sa loob ng transaction ng tumawag. Hawak ng tumawag ang lock ng sessions; binabasa ulit
     * nang naka-lock ang requests, bayad at check-ins para masunod ang kaka-record lang.
     *
     * @param  Collection<int, Reservation>  $bookings
     * @param  array<string, string>  $reasons  Y-m-d => why the office is closed
     * @return array{cancelled: list<int>, kept: list<int>, notified: int}
     */
    public function cancel(User $admin, Collection $bookings, array $reasons, ?string $reviewed = null): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A closed day cancels its bookings in the same transaction.');
        }
        $plan = $this->split(
            Reservation::withClosedDayRecords(lock: true)->whereKey($bookings->modelKeys())->lockForUpdate()->get());
        if ($reviewed !== null && $reviewed !== self::revision($plan)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reason' => 'Bookings changed. Review the affected appointments again before closing.']);
        }
        ['cancel' => $cancel, 'keep' => $keep] = $plan;
        foreach ($cancel as $reservation) {
            $date = $reservation->schedule->date;
            $this->followups->cancelForClosedDay($admin, $reservation,
                'The barangay office is closed on '.$date->format('F j, Y').'. Reason: '.$reasons[$date->toDateString()]);
        }
        $notified = 0;
        foreach ($cancel->groupBy('user_id') as $requests) {
            $notified += (int) $this->notifications->closedDay($requests->values(), $reasons);
        }
        // Nananatili ang appointment nila pero sarado ang office, kaya sinasabihan silang kokontakin sila ng office.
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
