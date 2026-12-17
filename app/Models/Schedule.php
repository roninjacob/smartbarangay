<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\SameDayBookingRule;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Schedule extends Model
{
    /** Sessions created from office hours; null means made by hand (including every slot from before 04b). */
    public const SOURCE_OFFICE_HOURS = 'office_hours';

    protected $fillable = [
        'date',
        'start_time',
        'end_time',
        'capacity',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        $now = now('Asia/Manila');

        return $query->where(function (Builder $query) use ($now) {
            $query->whereDate('date', '>', $now->toDateString())
                ->orWhere(fn (Builder $today) => $today->whereDate('date', $now->toDateString())->where('start_time', '>', $now->format('H:i:s')));
        });
    }

    public function startsInFuture(): bool
    {
        return $this->startsAfter(now('Asia/Manila'));
    }

    public function startsAfter(CarbonInterface $moment): bool
    {
        return Carbon::parse($this->date->toDateString().' '.$this->start_time, 'Asia/Manila')->gt($moment);
    }

    public function takesBookingsAt(SameDayBooking $booking, CarbonInterface $now): bool
    {
        return $booking->isOpen($this->date->toDateString(), $this->start_time, $this->end_time, $now);
    }

    /** "Morning" or "Afternoon" when the times are an office-hours session, otherwise null. */
    public function sessionName(): ?string
    {
        return OfficeHour::sessionNameFor($this->start_time, $this->end_time);
    }

    /** Not a session the office hours offer on this weekday, for example because people booked before the hours changed. */
    public function hasSpecialHours(): bool
    {
        return OfficeHour::isSpecialTime($this->date->dayOfWeek, $this->start_time, $this->end_time);
    }

    /** Why a session with active bookings cannot be turned off. */
    public static function bookedLockMessage(int $booked): string
    {
        return $booked.' '.($booked === 1 ? 'resident is' : 'residents are')." booked. This session can't be turned off."
            ." For an emergency, use 'Close this day' (residents will be notified).";
    }

    public function hasTimes(string $startTime, string $endTime): bool
    {
        return $this->start_time === $startTime && $this->end_time === $endTime;
    }

    /** "9:00 AM – 10:00 AM". */
    public function timeRange(): string
    {
        return self::formatRange($this->start_time, $this->end_time);
    }

    public static function formatRange(string $startTime, string $endTime): string
    {
        return Carbon::parse($startTime)->format('g:i A').' – '.Carbon::parse($endTime)->format('g:i A');
    }

    /** "Morning, 8:00 AM – 12:00 PM" for a session, otherwise the time range. The one label residents see. */
    public function timeLabel(): string
    {
        return self::labelFor($this->start_time, $this->end_time);
    }

    /** timeLabel() for plain start and end times ("08:00" or "08:00:00"). */
    public static function labelFor(string $startTime, string $endTime): string
    {
        $session = OfficeHour::sessionNameFor($startTime, $endTime);
        $range = self::formatRange($startTime, $endTime);

        return $session ? $session.', '.$range : $range;
    }

    public function occupiedReservations(): HasMany
    {
        return $this->reservations()->occupyingSlot();
    }

    public function remainingSlots(): int
    {
        return max(0, $this->capacity - ($this->occupied_reservations_count ?? $this->occupiedReservations()->count()));
    }

    // Call inside a transaction after locking this schedule. A locking read avoids stale MySQL snapshots.
    public function lockedOccupancy(): int
    {
        return $this->occupiedReservations()->lockForUpdate()->get(['id'])->count();
    }

    /** "past" or "upcoming" relative to the given Philippine time; today's slots split by start time. */
    public function scopeTimeView(Builder $query, string $view, CarbonInterface $asOf): Builder
    {
        return $query->where(function ($query) use ($view, $asOf) {
            $query->whereDate('date', $view === 'past' ? '<' : '>', $asOf->toDateString())
                ->orWhere(fn ($today) => $today->whereDate('date', $asOf->toDateString())
                    ->where('start_time', $view === 'past' ? '<=' : '>', $asOf->format('H:i:s')));
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Slots that still take bookings: every later date, and today's until SameDayBooking::closesAt() (the same rule in SQL). */
    public function scopeAcceptingBookings(Builder $query, SameDayBooking $booking, CarbonInterface $now): Builder
    {
        $limit = CarbonImmutable::instance($now)->addMinutes($booking->minutes);
        $column = $booking->rule === SameDayBookingRule::BeforeEnd ? 'end_time' : 'start_time';

        return $query->where(fn (Builder $query) => $query->whereDate('date', '>', $now->toDateString())
            ->when($limit->isSameDay($now), fn (Builder $query) => $query->orWhere(fn (Builder $today) => $today
                ->whereDate('date', $now->toDateString())->where($column, '>', $limit->format('H:i:s'))))
            ->when($booking->rule === SameDayBookingRule::BeforeEnd, fn (Builder $query) => $query->orWhere(fn (Builder $today) => $today
                ->whereDate('date', $now->toDateString())->where('start_time', '>', $now->format('H:i:s')))));
    }

    /** Active slots that still take bookings at $now, on or before $until, with at least one free place. */
    public function scopeOpenForBooking(Builder $query, SameDayBooking $booking, CarbonInterface $now, CarbonInterface $until): Builder
    {
        return $query->active()->acceptingBookings($booking, $now)->whereDate('date', '<=', $until->toDateString())
            ->where('capacity', '>', fn ($occupied) => $occupied->from('reservations')->selectRaw('COUNT(*)')
                ->whereColumn('reservations.schedule_id', 'schedules.id')
                ->whereIn('reservations.status', array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses())));
    }

    /** Slots on or before the last bookable date (the booking window). */
    public function scopeWithinBookingWindow(Builder $query, CarbonInterface $lastDate): Builder
    {
        return $query->whereDate('date', '<=', $lastDate->toDateString());
    }

    /** Leave out slots on the given Y-m-d dates (for example closed dates). */
    public function scopeExcludingDates(Builder $query, array $dates): Builder
    {
        return $query->when($dates !== [], fn (Builder $query) => $query->whereNot(function (Builder $query) use ($dates) {
            foreach ($dates as $date) {
                $query->orWhereDate('date', $date);
            }
        }));
    }

    /** Only slots on the given Y-m-d dates; an empty list matches nothing. */
    public function scopeOnDates(Builder $query, array $dates): Builder
    {
        return $dates === [] ? $query->whereRaw('1 = 0') : $query->where(function (Builder $query) use ($dates) {
            foreach ($dates as $date) {
                $query->orWhereDate('date', $date);
            }
        });
    }

    /** Slots with at least one active (slot-occupying) request. */
    public function scopeWithActiveBookings(Builder $query): Builder
    {
        return $query->whereHas('occupiedReservations');
    }

    /** Admin calendar day: every request on each slot (any status) with its resident and service, oldest first. */
    public function scopeWithCalendarBookings(Builder $query): Builder
    {
        return $query->with(['reservations' => fn ($reservations) => $reservations->select(['id', 'schedule_id', 'user_id', 'service_id', 'status', 'resident_snapshot'])
            ->orderBy('id')->with(['user:id,name', 'service:id,name'])]);
    }

    /** Active sessions on one date with their booked (slot-occupying) count, in time order. */
    public function scopeDaySessions(Builder $query, CarbonInterface $day): Builder
    {
        return $query->active()->onDate($day->toDateString())->withCount('occupiedReservations')->chronological();
    }

    public function scopeActiveStatus(Builder $query, ?string $status): Builder
    {
        return $query->when($status, fn ($query) => $query->where('is_active', $status === 'active'));
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query->when($from, fn ($query) => $query->whereDate('date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('date', '<=', $to));
    }

    /**
     * The id and status of every request on these slots. With $lock they are read with a lock, so a request
     * committed a moment ago is counted too (a plain count could still use an older MySQL snapshot).
     */
    public function scopeWithRequestStatuses(Builder $query, bool $lock = false): Builder
    {
        return $query->with(['reservations' => fn ($reservations) => $reservations->select(['id', 'schedule_id', 'status'])
            ->when($lock, fn ($query) => $query->lockForUpdate())]);
    }

    /** Active bookings among the requests loaded by withRequestStatuses(). */
    public function loadedOccupancy(): int
    {
        return $this->reservations->whereIn('status', ReservationStatus::occupyingStatuses())->count();
    }

    public function scopeOnDate(Builder $query, ?string $date): Builder
    {
        return $query->when($date, fn ($query) => $query->whereDate('date', $date));
    }

    public function scopeChronological(Builder $query, string $direction = 'asc'): Builder
    {
        return $query->orderBy('date', $direction)->orderBy('start_time', $direction)->orderBy('id', $direction);
    }
}
