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
 * Admin-only calendar data (Philippine dates): per-day totals, the bookings on one day and the bookings that
 * need action. Statuses come from ScheduleAvailability, so the admin and resident views always agree.
 * Resident names stay here, never in ScheduleAvailability's resident-facing output.
 */
class ScheduleCalendar
{
    /** The calendar shows months at most this far from the current month. */
    public const MAX_MONTHS_AWAY = 24;

    public const REASON_CLOSED = 'Closed day — handle manually';

    public const REASON_INACTIVE = 'Slot deactivated';

    public function __construct(private readonly ScheduleAvailability $availability) {}

    public function withinRange(CarbonImmutable $month, CarbonImmutable $today): bool
    {
        return abs((int) round($today->startOfMonth()->diffInMonths($month->startOfMonth()))) <= self::MAX_MONTHS_AWAY;
    }

    /**
     * Monday-first weeks for the month. Cells outside the month carry only their date. Three queries
     * (closures, open days, slots with grouped occupancy counts), whatever the number of slots and bookings.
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
     * Every slot on the date with its requests: occupying ones are "booked", the rest (Completed, Cancelled,
     * Rejected) are "other". Four queries: slots, requests, residents, services.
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
     * Active requests from today onward whose date is closed or whose slot is inactive, soonest first.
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

    public function needsActionCount(?CarbonInterface $now = null): int
    {
        $scope = $this->actionScope($now);

        return $scope === null ? 0 : Reservation::needingScheduleAction($scope[0], array_keys($scope[1]))->count();
    }

    /**
     * Today and the closed dates up to the last date with an active booking; null when nothing is booked from
     * today on (one query in that case).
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
     * Times of booked office-hours sessions that stayed when the office hours changed. Asks for the office hours
     * only when the day has a booked session.
     *
     * @return list<string>
     */
    private function keptTimes(Collection $active): array
    {
        return $active->filter(fn (Schedule $slot) => $slot->source === Schedule::SOURCE_OFFICE_HOURS
            && $slot->occupied_reservations_count > 0 && $slot->hasSpecialHours())
            ->map(fn (Schedule $slot) => $slot->timeRange())->values()->all();
    }

    /** One day's totals. Places and booked count active slots; "need action" counts bookings that cannot go ahead as booked. */
    private function summary(CarbonImmutable $date, Collection $slots, ?ScheduleClosure $closure, CarbonImmutable $now, CarbonImmutable $today, CarbonImmutable $lastBookable, SameDayBooking $booking): array
    {
        $active = $slots->where('is_active', true)->values();
        $slotData = $active->map(fn (Schedule $slot) => $this->availability->slot($slot, $now, $booking))->all();
        $status = $this->availability->dayStatus($date, $today, $lastBookable, $closure !== null, $slotData, $active->pluck('capacity')->all());
        $bookings = (int) $slots->sum('occupied_reservations_count');

        return [
            'date' => $date, 'key' => $date->toDateString(), 'status' => $status,
            // Today is not a past day yet; only its sessions stopped taking bookings.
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
