<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Models\BarangaySetting;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Iisang source kung puwedeng mag-book (Manila dates at oras): closures, open days, booking window at natitirang slots.
 * Ang bakante ay gumagamit ng ReservationStatus::occupyingStatuses().
 */
class ScheduleAvailability
{
    /**
     * "Few left": kapag ang bakante ay hanggang ganito, o hanggang ganitong bahagi ng capacity, alinman ang mas malaki.
     */
    public const FEW_LEFT_MINIMUM = 2;

    public const FEW_LEFT_SHARE = 0.2;

    public const CLOSED_MESSAGE = 'The barangay office is closed on that day. Please choose another date.';

    public const NOT_OPEN_MESSAGE = 'That date is not open for booking yet.';

    /** True kapag kaunti na lang ang bakante. */
    public static function isFewLeft(int $remaining, int $capacity): bool
    {
        return $remaining > 0 && $remaining <= max(self::FEW_LEFT_MINIMUM, $capacity * self::FEW_LEFT_SHARE);
    }

    /** Oras ngayon sa Manila. */
    public function now(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone('Asia/Manila');
    }

    /** Petsa ngayon sa Manila. */
    public function today(?CarbonInterface $now = null): CarbonImmutable
    {
        return $this->now($now)->startOfDay();
    }

    /** Huling petsa na puwedeng i-book ng residents (scheduling.max_days_ahead na araw mula ngayon). */
    public function lastBookableDate(?CarbonInterface $now = null): CarbonImmutable
    {
        return $this->today($now)->addDays(max(0, (int) config('scheduling.max_days_ahead', 60)));
    }

    /**
     * Query: saradong petsa sa range kasama ang reason. Sarado kapag sakop ng date-range closure, o ng lingguhang
     * closure at hindi open day. Dalawang query lang kahit gaano kahaba. Kapag naka-lock sa transaction, pinakabagong
     * closures ang nakikita sa MySQL/MariaDB.
     *
     * @return array<string, string> Y-m-d => reason
     */
    public function closedDates(CarbonInterface $from, CarbonInterface $to, bool $lock = false): array
    {
        return array_map(fn (ScheduleClosure $closure) => $closure->reason, $this->closingClosures($from, $to, $lock));
    }

    /**
     * Query: closure na nagsasara sa bawat saradong petsa (mas nananaig ang date-range kaysa lingguhan).
     *
     * @return array<string, ScheduleClosure> Y-m-d => closure
     */
    public function closingClosures(CarbonInterface $from, CarbonInterface $to, bool $lock = false): array
    {
        $from = $this->day($from);
        $to = $this->day($to);
        if ($from->gt($to)) {
            return [];
        }
        $closures = ScheduleClosure::overlapping($from, $to)->when($lock, fn ($query) => $query->sharedLock())->orderBy('id')->get()
            ->sortBy(fn (ScheduleClosure $closure) => $closure->isWeekly() ? 1 : 0);
        if ($closures->isEmpty()) {
            return [];
        }
        $openDays = ScheduleOpenDay::between($from, $to)->when($lock, fn ($query) => $query->sharedLock())->get(['date'])
            ->mapWithKeys(fn (ScheduleOpenDay $day) => [$day->date->toDateString() => true]);
        $closed = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            foreach ($closures as $closure) {
                if ($closure->coversDate($date) && (! $closure->isWeekly() || ! $openDays->has($key))) {
                    $closed[$key] = $closure;
                    break;
                }
            }
        }

        return $closed;
    }

    /** Saradong petsa sa booking window, para hindi isama ang slots nila sa wizard. */
    public function closedDatesInWindow(?CarbonInterface $now = null): array
    {
        return array_keys($this->closedDates($this->today($now), $this->lastBookableDate($now)));
    }

    /**
     * Kung tumatanggap pa ng booking ang session ngayon (SameDayBooking). Gumagamit ng $lock ang submit para mabasa ang
     * pinakabagong setting.
     */
    public function acceptsBooking(Schedule $schedule, ?CarbonInterface $now = null, bool $lock = false): bool
    {
        return $schedule->takesBookingsAt(BarangaySetting::sameDayBooking($lock), $this->now($now));
    }

    /**
     * Kung bakit hindi ma-book ang petsa ng slot ngayon, o null. Ang tumatawag ang nagche-check ng closing time at
     * bakante.
     */
    public function bookingProblem(Schedule $schedule, ?CarbonInterface $now = null, bool $lock = false): ?string
    {
        $date = $this->day($schedule->date);
        if ($this->closedDates($date, $date, $lock) !== []) {
            return self::CLOSED_MESSAGE;
        }

        return $date->gt($this->lastBookableDate($now)) ? self::NOT_OPEN_MESSAGE : null;
    }

    /**
     * Query: availability ng bawat petsa sa range na ligtas para sa resident: status, bakante at oras lang. Isang query
     * para sa slots na may bilang, plus dalawang closure queries; isa pa kapag may slots ngayon at walang same-day rule
     * na ipinasa.
     *
     * @return array<string, array{date: string, status: string, label: string, reason: ?string, remaining: int, slots: list<array{id: int, start_time: string, end_time: string, remaining: int, status: string, label: string}>}>
     */
    public function days(CarbonInterface $from, CarbonInterface $to, ?CarbonInterface $now = null, ?SameDayBooking $booking = null): array
    {
        $now = $this->now($now);
        $from = $this->day($from);
        $to = $this->day($to);
        $today = $this->today($now);
        $lastDate = $this->lastBookableDate($now);
        $closed = $this->closedDates($from, $to);
        $slotsByDate = Schedule::active()->betweenDates($from->toDateString(), $to->toDateString())
            ->withCount('occupiedReservations')->chronological()->get(['id', 'date', 'start_time', 'end_time', 'capacity'])
            ->groupBy(fn (Schedule $slot) => $slot->date->toDateString());
        $booking ??= $this->sameDayBookingFor($slotsByDate, $today);
        $days = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $models = ($slotsByDate[$key] ?? collect())->values();
            $slots = $models->map(fn (Schedule $slot) => $this->slot($slot, $now, $booking))->all();
            $status = $this->dayStatus($date, $today, $lastDate, isset($closed[$key]), $slots, $models->pluck('capacity')->all());
            $open = in_array($status, [AvailabilityStatus::Full, AvailabilityStatus::FewLeft, AvailabilityStatus::Available], true);
            $days[$key] = [
                'date' => $key, 'status' => $status->value, 'label' => $status->label(),
                'reason' => $status === AvailabilityStatus::Closed ? $closed[$key] : null,
                'remaining' => $open ? array_sum(array_column($slots, 'remaining')) : 0,
                'slots' => $open ? $slots : [],
            ];
        }

        return $days;
    }

    /** Isang buwan sa calendar, Manila dates. */
    public function month(int $year, int $month, ?CarbonInterface $now = null, ?SameDayBooking $booking = null): array
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Manila');

        return $this->days($first, $first->endOfMonth(), $now, $booking);
    }

    /**
     * Same-day rule, binabasa lang kapag may slot ngayong araw; walang binabago sa ibang petsa.
     *
     * @param  SupportCollection<string, mixed>  $slotsByDate  keyed by Y-m-d
     */
    public function sameDayBookingFor(SupportCollection $slotsByDate, CarbonImmutable $today): SameDayBooking
    {
        return $slotsByDate->has($today->toDateString()) ? BarangaySetting::sameDayBooking() : new SameDayBooking;
    }

    /**
     * Past ang slot na hindi na tumatanggap ng booking (nagsimula na, o lampas na ang closing time ngayon).
     *
     * @return array{id: int, start_time: string, end_time: string, remaining: int, status: string, label: string}
     */
    public function slot(Schedule $slot, ?CarbonInterface $now = null, ?SameDayBooking $booking = null): array
    {
        $remaining = max(0, $slot->capacity - (int) ($slot->occupied_reservations_count ?? $slot->occupiedReservations()->count()));
        $status = match (true) {
            ! $slot->takesBookingsAt($booking ?? BarangaySetting::sameDayBooking(), $this->now($now)) => AvailabilityStatus::Past,
            $remaining === 0 => AvailabilityStatus::Full,
            self::isFewLeft($remaining, $slot->capacity) => AvailabilityStatus::FewLeft,
            default => AvailabilityStatus::Available,
        };

        return ['id' => $slot->id, 'start_time' => substr($slot->start_time, 0, 5), 'end_time' => substr($slot->end_time, 0, 5),
            'remaining' => $status === AvailabilityStatus::Past ? 0 : $remaining, 'status' => $status->value, 'label' => $status->label()];
    }

    /** Query: active na requests na may slot sa range, para ma-review ni admin bago o pagkatapos isara. */
    public function bookingsOn(CarbonInterface $from, ?CarbonInterface $to = null): Collection
    {
        return Reservation::occupyingSlot()->onScheduleDates($this->day($from), $to ? $this->day($to) : null)
            ->with(['schedule:id,date,start_time,end_time', 'service:id,name', 'user:id,name'])->get()
            ->sortBy(fn (Reservation $reservation) => $reservation->schedule->date->toDateString().' '.$reservation->schedule->start_time)->values();
    }

    /** Query: active na requests ngayon o susunod na araw na sakop ng closure na ito. */
    public function bookingsAffectedBy(ScheduleClosure $closure, ?CarbonInterface $now = null): Collection
    {
        $from = $closure->start_date->toDateString() > $this->today($now)->toDateString() ? $closure->start_date : $this->today($now);

        return $this->bookingsOn($from, $closure->end_date)
            ->filter(fn (Reservation $reservation) => $closure->coversDate($this->day($reservation->schedule->date)))->values();
    }

    /**
     * Status ng petsa ayon sa order: Past, Closed, Not open yet, tapos galing sa active slots (tingnan ang slot()).
     *
     * @param  list<array{remaining: int, status: string}>  $slots
     * @param  list<int>  $capacities  same order as $slots
     */
    public function dayStatus(CarbonImmutable $date, CarbonImmutable $today, CarbonImmutable $lastDate, bool $closed, array $slots, array $capacities): AvailabilityStatus
    {
        return match (true) {
            $date->lt($today) => AvailabilityStatus::Past,
            $closed => AvailabilityStatus::Closed,
            $date->gt($lastDate) => AvailabilityStatus::NotOpenYet,
            default => $this->dateStatus($slots, $capacities),
        };
    }

    /**
     * Status ng petsa galing sa slots na tumatanggap pa: Full kapag wala nang bakante, "Few left" sa parehong rule
     * gamit ang totals ng araw.
     *
     * @param  list<array{remaining: int, status: string}>  $slots
     * @param  list<int>  $capacities  same order as $slots
     */
    private function dateStatus(array $slots, array $capacities): AvailabilityStatus
    {
        $upcoming = array_keys(array_filter($slots, fn (array $slot) => $slot['status'] !== AvailabilityStatus::Past->value));
        if ($upcoming === []) {
            return $slots === [] ? AvailabilityStatus::NoSlots : AvailabilityStatus::Past;
        }
        $remaining = array_sum(array_map(fn (int $index) => $slots[$index]['remaining'], $upcoming));
        $capacity = array_sum(array_map(fn (int $index) => $capacities[$index], $upcoming));

        return match (true) {
            $remaining === 0 => AvailabilityStatus::Full,
            self::isFewLeft($remaining, $capacity) => AvailabilityStatus::FewLeft,
            default => AvailabilityStatus::Available,
        };
    }

    /** Petsa sa Manila calendar; hindi binabago ang Y-m-d. */
    public function day(CarbonInterface $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value->toDateString(), 'Asia/Manila');
    }
}
