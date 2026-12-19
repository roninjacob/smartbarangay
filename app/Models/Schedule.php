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

/** Isang slot o session sa isang araw: oras, capacity at kung active. */
class Schedule extends Model
{
    /** Sessions na gawa ng office hours; null kapag gawang-kamay (kasama ang lahat ng lumang slots). */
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

    public function startsInFuture(): bool
    {
        return $this->startsAfter(now('Asia/Manila'));
    }

    public function startsAfter(CarbonInterface $moment): bool
    {
        return Carbon::parse($this->date->toDateString().' '.$this->start_time, 'Asia/Manila')->gt($moment);
    }

    /** Tapos na ang session (Manila time). */
    public function endedBy(CarbonInterface $moment): bool
    {
        return Carbon::parse($this->date->toDateString().' '.$this->end_time, 'Asia/Manila')->lte($moment);
    }

    public function takesBookingsAt(SameDayBooking $booking, CarbonInterface $now): bool
    {
        return $booking->isOpen($this->date->toDateString(), $this->start_time, $this->end_time, $now);
    }

    /** "Morning" o "Afternoon" kapag office-hours session ang oras, kung hindi null. */
    public function sessionName(): ?string
    {
        return OfficeHour::sessionNameFor($this->start_time, $this->end_time);
    }

    /** Hindi ito session na inaalok ng office hours sa araw na ito, halimbawa may nag-book bago pinalitan ang oras. */
    public function hasSpecialHours(): bool
    {
        return OfficeHour::isSpecialTime($this->date->dayOfWeek, $this->start_time, $this->end_time);
    }

    /** Kung bakit hindi puwedeng patayin ang session na may active na bookings. */
    public static function bookedLockMessage(int $booked): string
    {
        return $booked.' '.($booked === 1 ? 'resident is' : 'residents are')." booked. This session can't be turned off."
            ." To stop this day for an emergency, use 'Close this day'.";
    }

    public function hasTimes(string $startTime, string $endTime): bool
    {
        return $this->start_time === $startTime && $this->end_time === $endTime;
    }

    public function bookingWindow(): array
    {
        return [$this->date->toDateString(), $this->start_time, $this->end_time];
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

    /**
     * "Morning, 8:00 AM – 12:00 PM" kapag session, kung hindi ang oras lang. Ito ang label na nakikita ng residents.
     */
    public function timeLabel(): string
    {
        return self::labelFor($this->start_time, $this->end_time);
    }

    /** timeLabel() para sa simpleng start at end time ("08:00" o "08:00:00"). */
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

    // Tawagin sa loob ng transaction pagkatapos i-lock ang schedule. Naka-lock ang read para hindi lumang MySQL
    // snapshot ang mabasa.
    public function lockedOccupancy(): int
    {
        return $this->occupiedReservations()->lockForUpdate()->get(['id'])->count();
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        $now = now('Asia/Manila');

        return $query->where(function (Builder $query) use ($now) {
            $query->whereDate('date', '>', $now->toDateString())
                ->orWhere(fn (Builder $today) => $today->whereDate('date', $now->toDateString())->where('start_time', '>', $now->format('H:i:s')));
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Query: slots na tumatanggap pa ng booking: lahat ng susunod na petsa, at ngayong araw hanggang
     * SameDayBooking::closesAt().
     */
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

    /** Query: active na slots na tumatanggap pa ng booking sa $now, hanggang $until, at may kahit isang bakante. */
    public function scopeOpenForBooking(Builder $query, SameDayBooking $booking, CarbonInterface $now, CarbonInterface $until): Builder
    {
        return $query->active()->acceptingBookings($booking, $now)->whereDate('date', '<=', $until->toDateString())
            ->where('capacity', '>', fn ($occupied) => $occupied->from('reservations')->selectRaw('COUNT(*)')
                ->whereColumn('reservations.schedule_id', 'schedules.id')
                ->whereIn('reservations.status', array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses())));
    }

    /** Query: slots hanggang sa huling petsa na puwedeng i-book (booking window). */
    public function scopeWithinBookingWindow(Builder $query, CarbonInterface $lastDate): Builder
    {
        return $query->whereDate('date', '<=', $lastDate->toDateString());
    }

    /** Query: hindi kasama ang slots sa mga petsang ito (halimbawa sarado). */
    public function scopeExcludingDates(Builder $query, array $dates): Builder
    {
        return $query->when($dates !== [], fn (Builder $query) => $query->whereNot(function (Builder $query) use ($dates) {
            foreach ($dates as $date) {
                $query->orWhereDate('date', $date);
            }
        }));
    }

    /** Query: slots lang sa mga petsang ito; walang lalabas kapag empty ang listahan. */
    public function scopeOnDates(Builder $query, array $dates): Builder
    {
        return $dates === [] ? $query->whereRaw('1 = 0') : $query->where(function (Builder $query) use ($dates) {
            foreach ($dates as $date) {
                $query->orWhereDate('date', $date);
            }
        });
    }

    /** Query: slots na may kahit isang active na request. */
    public function scopeWithActiveBookings(Builder $query): Builder
    {
        return $query->whereHas('occupiedReservations');
    }

    /**
     * Query: isang araw sa calendar ni admin: lahat ng request sa bawat slot kasama ang resident at service, pinakaluma
     * muna.
     */
    public function scopeWithCalendarBookings(Builder $query): Builder
    {
        return $query->with(['reservations' => fn ($reservations) => $reservations->select(['id', 'schedule_id', 'user_id', 'service_id', 'status', 'resident_snapshot'])
            ->orderBy('id')->with(['user:id,name', 'service:id,name'])]);
    }

    /** Query: active na sessions sa isang petsa kasama kung ilan ang naka-book, ayon sa oras. */
    public function scopeDaySessions(Builder $query, CarbonInterface $day): Builder
    {
        return $query->active()->onDate($day->toDateString())->withCount('occupiedReservations')->chronological();
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query->when($from, fn ($query) => $query->whereDate('date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('date', '<=', $to));
    }

    /**
     * Query: id at status ng lahat ng request sa slots. Kapag $lock, naka-lock ang read para mabilang din ang
     * kaka-commit lang.
     */
    public function scopeWithRequestStatuses(Builder $query, bool $lock = false): Builder
    {
        return $query->with(['reservations' => fn ($reservations) => $reservations->select(['id', 'schedule_id', 'status'])
            ->when($lock, fn ($query) => $query->lockForUpdate())]);
    }

    /** Bilang ng active na bookings sa requests na na-load ng withRequestStatuses(). */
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
