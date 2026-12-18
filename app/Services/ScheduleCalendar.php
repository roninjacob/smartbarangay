<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Enums\ReservationStatus;
use App\Enums\SessionState;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Data ng calendar ni admin (Manila dates): totals bawat araw, bookings sa isang araw at bookings na kailangang
 * aksyunan. Galing sa ScheduleAvailability ang status, kaya laging tugma ang view ni admin at resident. Dito lang ang
 * pangalan ng residents, hindi sa output ng ScheduleAvailability.
 */
class ScheduleCalendar
{
    /** Hanggang ganito kalayo sa kasalukuyang buwan lang ang ipinapakita ng calendar. */
    public const MAX_MONTHS_AWAY = 24;

    public const REASON_CLOSED = 'Closed day — handle manually';

    public const REASON_INACTIVE = 'Slot deactivated';

    public function __construct(private readonly ScheduleAvailability $availability) {}

    /** True kapag nasa loob ng pinapayagang range ang buwan. */
    public function withinRange(CarbonImmutable $month, CarbonImmutable $today): bool
    {
        return abs((int) round($today->startOfMonth()->diffInMonths($month->startOfMonth()))) <= self::MAX_MONTHS_AWAY;
    }

    /**
     * Query: Monday-first na mga linggo ng buwan. Petsa lang ang laman ng cells sa labas ng buwan. Tatlong query
     * (closures, open days, slots na may bilang) kahit ilan ang slots at bookings.
     *
     * @return array{days: array<string, array>, weeks: list<list<array{date: CarbonImmutable, day: ?array}>>}
     */
    public function month(CarbonImmutable $first, ?CarbonInterface $now = null, ?SameDayBooking $booking = null): array
    {
        $now = $this->availability->now($now);
        $today = $this->availability->today($now);
        $lastBookable = $this->availability->lastBookableDate($now);
        $first = $first->startOfMonth()->startOfDay();
        $last = $first->endOfMonth()->startOfDay();
        $closures = $this->availability->closingClosures($first, $last);
        $slotsByDate = Schedule::betweenDates($first->toDateString(), $last->toDateString())->withCount('occupiedReservations')
            ->chronological()->get(['id', 'date', 'start_time', 'end_time', 'capacity', 'is_active', 'source'])
            ->groupBy(fn (Schedule $slot) => $slot->date->toDateString());
        $booking ??= $this->availability->sameDayBookingFor($slotsByDate, $today);
        $days = [];
        for ($date = $first; $date->lte($last); $date = $date->addDay()) {
            $key = $date->toDateString();
            $days[$key] = $this->summary($date, ($slotsByDate[$key] ?? collect())->values(), $closures[$key] ?? null, $now, $today, $lastBookable, $booking);
        }
        $cells = [];
        for ($date = $first->startOfWeek(CarbonInterface::MONDAY); $date->lte($last->endOfWeek(CarbonInterface::SUNDAY)); $date = $date->addDay()) {
            $cells[] = ['date' => $date, 'day' => $days[$date->toDateString()] ?? null];
        }

        return ['days' => $days, 'weeks' => array_chunk($cells, 7)];
    }

    /**
     * Query: lahat ng slot sa petsa kasama ang requests: "booked" ang may hawak ng slot, "other" ang Completed,
     * Cancelled at Rejected. Apat na query: slots, requests, residents, services.
     *
     * @param  SameDayBooking  $booking  when booking for today closes
     * @param  bool  $closed  a closure covers the date
     * @return list<array{schedule: Schedule, booked: Collection, other: Collection, remaining: int, started: bool, state: SessionState, bookable: bool, closedAt: ?CarbonImmutable}>
     */
    public function daySlots(CarbonImmutable $date, SameDayBooking $booking, bool $closed = false, ?CarbonInterface $now = null): array
    {
        $now = $this->availability->now($now);
        $occupying = ReservationStatus::occupyingStatuses();

        return Schedule::onDate($date->toDateString())->withCalendarBookings()->chronological()->get()
            ->map(function (Schedule $slot) use ($occupying, $now, $booking, $closed): array {
                [$booked, $other] = $slot->reservations->partition(fn (Reservation $reservation) => in_array($reservation->status, $occupying, true));

                return ['schedule' => $slot, 'booked' => $booked->values(), 'other' => $other->values(),
                    'remaining' => max(0, $slot->capacity - $booked->count()), 'started' => ! $slot->startsAfter($now),
                    ...$this->sessionState($slot, $booking, $closed, $now)];
            })->all();
    }

    /** @return array{state: SessionState, bookable: bool, closedAt: ?CarbonImmutable} closedAt = when booking closed, today only */
    private function sessionState(Schedule $slot, SameDayBooking $booking, bool $closed, CarbonImmutable $now): array
    {
        $bookable = $slot->takesBookingsAt($booking, $now);
        $state = match (true) {
            ! $slot->is_active => SessionState::Off,
            $slot->endedBy($now) => SessionState::Ended,
            ! $slot->startsAfter($now) => SessionState::InProgress,
            $closed => SessionState::DayClosed,
            ! $bookable => SessionState::BookingClosed,
            default => SessionState::Open,
        };

        return ['state' => $state, 'bookable' => $bookable,
            'closedAt' => ! $bookable && $slot->is_active && $slot->date->toDateString() === $now->toDateString()
                ? $booking->closesAt($slot->date->toDateString(), $slot->start_time, $slot->end_time) : null];
    }

    /**
     * Query: active na requests mula ngayon na sarado ang petsa o inactive ang slot, pinakamalapit muna.
     *
     * @return Collection<int, array{reservation: Reservation, reason: string}>
     */
    public function needsAction(?CarbonInterface $now = null): Collection
    {
        $scope = $this->actionScope($now);
        if ($scope === null) {
            return collect();
        }
        [$today, $closed] = $scope;

        return Reservation::needingScheduleAction($today, array_keys($closed))
            ->with(['schedule:id,date,start_time,end_time,is_active', 'service:id,name', 'user:id,name'])->get()
            ->sortBy(fn (Reservation $reservation) => $reservation->schedule->date->toDateString().' '.$reservation->schedule->start_time.' '.str_pad((string) $reservation->id, 10, '0', STR_PAD_LEFT))
            ->map(fn (Reservation $reservation) => ['reservation' => $reservation,
                'reason' => isset($closed[$reservation->schedule->date->toDateString()]) ? self::REASON_CLOSED : self::REASON_INACTIVE])
            ->values();
    }

    /** Ilang booking ang kailangang aksyunan. */
    public function needsActionCount(?CarbonInterface $now = null): int
    {
        $scope = $this->actionScope($now);

        return $scope === null ? 0 : Reservation::needingScheduleAction($scope[0], array_keys($scope[1]))->count();
    }

    /**
     * Ngayon at ang saradong petsa hanggang sa huling petsang may active na booking; null kapag walang booked mula
     * ngayon (isang query lang).
     *
     * @return array{0: CarbonImmutable, 1: array<string, string>}|null
     */
    private function actionScope(?CarbonInterface $now): ?array
    {
        $today = $this->availability->today($now);
        $last = Schedule::betweenDates($today->toDateString(), null)->withActiveBookings()->max('date');
        if ($last === null) {
            return null;
        }

        return [$today, $this->availability->closedDates($today, CarbonImmutable::parse(substr((string) $last, 0, 10), 'Asia/Manila'))];
    }

    /**
     * Oras ng booked na office-hours sessions na naiwan nang nagbago ang office hours. Hinahanap lang kapag may booked
     * na session ang araw.
     *
     * @return list<string>
     */
    private function keptTimes(Collection $active): array
    {
        return $active->filter(fn (Schedule $slot) => $slot->source === Schedule::SOURCE_OFFICE_HOURS
            && $slot->occupied_reservations_count > 0 && $slot->hasSpecialHours())
            ->map(fn (Schedule $slot) => $slot->timeRange())->values()->all();
    }

    /**
     * Totals ng isang araw. Active slots lang ang bilang ng places at booked; "need action" ang bookings na hindi
     * matutuloy.
     */
    private function summary(CarbonImmutable $date, Collection $slots, ?ScheduleClosure $closure, CarbonImmutable $now, CarbonImmutable $today, CarbonImmutable $lastBookable, SameDayBooking $booking): array
    {
        $active = $slots->where('is_active', true)->values();
        $slotData = $active->map(fn (Schedule $slot) => $this->availability->slot($slot, $now, $booking))->all();
        $status = $this->availability->dayStatus($date, $today, $lastBookable, $closure !== null, $slotData, $active->pluck('capacity')->all());
        $bookings = (int) $slots->sum('occupied_reservations_count');

        return [
            'date' => $date, 'key' => $date->toDateString(), 'status' => $status,
            // Hindi pa past ang araw na ito; ang sessions lang ang huminto sa pagtanggap.
            'label' => $status === AvailabilityStatus::Past && $date->equalTo($today) ? 'Booking closed' : $status->label(),
            'reason' => $closure?->reason, 'closure' => $closure,
            'slots' => $active->count(), 'inactiveSlots' => $slots->count() - $active->count(),
            'places' => (int) $active->sum('capacity'), 'booked' => (int) $active->sum('occupied_reservations_count'),
            'bookings' => $bookings,
            'needsAction' => $date->lt($today) ? 0 : ($closure ? $bookings : (int) $slots->where('is_active', false)->sum('occupied_reservations_count')),
            'keptTimes' => $closure !== null || $date->lt($today) ? [] : $this->keptTimes($active),
            'isToday' => $date->equalTo($today), 'isPast' => $date->lt($today),
            'hasContent' => $slots->isNotEmpty() || $closure !== null,
        ];
    }
}
