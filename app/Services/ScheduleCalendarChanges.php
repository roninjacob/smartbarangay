<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Models\User;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin changes to the appointment calendar: closures, open days, a day's capacity, opening a non-office
 * day, one session on or off, and the same-day closing time. Each change runs in one transaction with the admin row lock and a
 * ConfigurationAudit entry. Closing a date cancels its bookings (ClosedDayBookings) and never deletes slots.
 */
class ScheduleCalendarChanges
{
    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ConfigurationAudit $audit,
        private readonly ClosedDayBookings $closedDays) {}

    /** @return array{closure: ScheduleClosure, cancelled: list<int>, kept: list<int>, notified: int} request numbers; kept = the office handles them */
    public function addClosure(User $admin, array $data): array
    {
        return DB::transaction(function () use ($admin, $data): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $start = CarbonImmutable::parse($data['start_date'], 'Asia/Manila');
            $this->lockBookableSlots($start, isset($data['end_date']) ? CarbonImmutable::parse($data['end_date'], 'Asia/Manila') : null);
            $closure = new ScheduleClosure;
            $closure->forceFill([...$data, 'created_by' => $admin->id])->save();
            $result = $this->cancelClosed($admin, $this->availability->bookingsAffectedBy($closure));
            $this->audit->record($admin, $closure, 'created', [], [...$this->audit->values($closure), ...self::cancelledValues($result)]);

            return ['closure' => $closure, ...$result];
        });
    }

    /** The bookings a new closure would cancel and the ones it would leave for the admin. Changes nothing. */
    public function closureImpact(array $data): array
    {
        return $this->closedDays->plan($this->availability->bookingsAffectedBy((new ScheduleClosure)->forceFill($data)));
    }

    /** The same for an open day that is removed while a weekly closure covers its date. */
    public function openDayImpact(ScheduleOpenDay $openDay): array
    {
        $date = $this->availability->day($openDay->date);
        $closesAgain = $date->gte($this->availability->today())
            && ScheduleClosure::overlapping($date, $date)->get()->contains(fn (ScheduleClosure $closure) => $closure->coversDate($date));

        return $this->closedDays->plan($closesAgain ? $this->availability->bookingsOn($date, $date) : new Collection);
    }

    public function removeClosure(User $admin, ScheduleClosure $closure): void
    {
        DB::transaction(function () use ($admin, $closure): void {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $locked = ScheduleClosure::lockForUpdate()->findOrFail($closure->id);
            $old = $this->audit->values($locked);
            $locked->delete();
            $this->audit->record($admin, $locked, 'deleted', $old, []);
        });
    }

    public function addOpenDay(User $admin, array $data): ScheduleOpenDay
    {
        try {
            return DB::transaction(function () use ($admin, $data): ScheduleOpenDay {
                app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                $day = new ScheduleOpenDay;
                $day->forceFill([...$data, 'created_by' => $admin->id])->save();
                $this->audit->record($admin, $day, 'created', [], $this->audit->values($day));

                return $day;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['date' => 'This date is already an open day.'])->errorBag('openDay');
        }
    }

    /**
     * Removing an open day can close the date again, so its bookings are cancelled like with a new closure.
     *
     * @return array{cancelled: list<int>, kept: list<int>, notified: int}
     */
    public function removeOpenDay(User $admin, ScheduleOpenDay $openDay): array
    {
        return DB::transaction(function () use ($admin, $openDay): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $locked = ScheduleOpenDay::lockForUpdate()->findOrFail($openDay->id);
            $date = CarbonImmutable::parse($locked->date->toDateString(), 'Asia/Manila');
            $this->lockBookableSlots($date, $date);
            $old = $this->audit->values($locked);
            $locked->delete();
            $result = $this->cancelClosed($admin, $date->gte($this->availability->today()) ? $this->availability->bookingsOn($date, $date) : new Collection);
            $this->audit->record($admin, $locked, 'deleted', $old, self::cancelledValues($result));

            return $result;
        });
    }

    /** When booking for today closes. Without a saved row the default is in effect, so the log still shows old and new. */
    public function updateSameDayBooking(User $admin, SameDayBooking $booking): void
    {
        DB::transaction(function () use ($admin, $booking): void {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $setting = BarangaySetting::query()->where('key', BarangaySetting::SAME_DAY_BOOKING)->lockForUpdate()->first()
                ?? (new BarangaySetting)->forceFill(['key' => BarangaySetting::SAME_DAY_BOOKING, 'value' => (new SameDayBooking)->stored()]);
            if ($setting->value === $booking->stored()) {
                return;
            }
            $old = $this->audit->values($setting);
            $setting->forceFill(['value' => $booking->stored()])->save();
            $this->audit->record($admin, $setting, 'updated', $old, $this->audit->values($setting));
        });
    }

    /** Audit details: who was cancelled and who the office still has to handle. Only when somebody was booked. */
    private static function cancelledValues(array $result): array
    {
        return array_filter(['bookings_cancelled' => count($result['cancelled']), 'cancelled_requests' => $result['cancelled'],
            'kept_requests' => $result['kept'], 'residents_notified' => $result['notified']]);
    }

    /**
     * Cancels the bookings whose date is really closed now (an open day can override a weekly closure). Residents who only
     * chose that day for their pickup are asked to choose another one.
     *
     * @return array{cancelled: list<int>, kept: list<int>, notified: int}
     */
    private function cancelClosed(User $admin, Collection $bookings): array
    {
        app(PickupPlans::class)->closeChosenDays();
        $dates = $bookings->map(fn (Reservation $booking) => $this->availability->day($booking->schedule->date));
        $reasons = $bookings->isEmpty() ? [] : $this->availability->closedDates($dates->min(), $dates->max());

        return $this->closedDays->cancel($admin, $bookings->filter(fn (Reservation $booking) => isset($reasons[$booking->schedule->date->toDateString()])), $reasons);
    }

    /** Turns one session on or off. A session people booked stays on; booked residents are counted under the lock. */
    public function setSessionActive(User $admin, Schedule $schedule, bool $active): void
    {
        DB::transaction(function () use ($admin, $schedule, $active): void {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $locked = Schedule::lockForUpdate()->findOrFail($schedule->id);
            if ($active && ! $locked->startsInFuture()) {
                throw ValidationException::withMessages(['is_active' => 'This session has already started and cannot be turned on.']);
            }
            if (! $active && $locked->is_active && ($booked = $locked->lockedOccupancy()) > 0) {
                throw ValidationException::withMessages(['is_active' => Schedule::bookedLockMessage($booked)]);
            }
            $old = $this->audit->values($locked);
            $locked->update(['is_active' => $active]);
            $this->audit->record($admin, $locked, 'updated', $old, $this->audit->values($locked));
        });
    }

    /**
     * Sets each session's capacity on one date. A capacity can never go below the session's active bookings.
     *
     * @param  array<int, int>  $capacities  schedule id => capacity
     */
    public function updateDayCapacity(User $admin, CarbonImmutable $date, array $capacities): int
    {
        return DB::transaction(function () use ($admin, $date, $capacities): int {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $changed = 0;
            $slots = Schedule::onDate($date->toDateString())->whereKey(array_keys($capacities))->lockForUpdate()->get();
            if ($slots->count() !== count($capacities)) {
                throw ValidationException::withMessages(['capacities' => 'Some of these sessions are not on this day. Reload the page and try again.'])->errorBag('dayCapacity');
            }
            $booking = BarangaySetting::sameDayBooking();
            foreach ($slots as $slot) {
                $capacity = $capacities[$slot->id];
                if ($capacity !== $slot->capacity && ! $slot->takesBookingsAt($booking, $this->availability->now())) {
                    throw ValidationException::withMessages(['capacities.'.$slot->id => 'Booking for this session has closed, so its capacity can no longer be changed.'])->errorBag('dayCapacity');
                }
                if ($capacity < $slot->lockedOccupancy()) {
                    throw ValidationException::withMessages(['capacities.'.$slot->id => 'Capacity cannot be lower than the number of occupying reservations.'])->errorBag('dayCapacity');
                }
                if ($capacity === $slot->capacity) {
                    continue;
                }
                $old = $this->audit->values($slot);
                $slot->update(['capacity' => $capacity]);
                $this->audit->record($admin, $slot, 'updated', $old, $this->audit->values($slot));
                $changed++;
            }

            return $changed;
        });
    }

    /**
     * Opens a day that is not an office day: creates the chosen sessions (office-hours times and capacity) as
     * slots made by hand, so the daily office-hours run leaves the date alone.
     *
     * @param  list<string>  $sessions  morning and/or afternoon
     */
    public function openDaySessions(User $admin, CarbonImmutable $date, array $sessions, ?CarbonInterface $now = null): int
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['sessions' => $message])->errorBag('openSessions');
        try {
            return DB::transaction(function () use ($admin, $date, $sessions, $now, $fail): int {
                app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                if ($this->availability->closedDates($date, $date, true) !== []) {
                    $fail('This day is closed. Reopen it first.');
                }
                if (Schedule::onDate($date->toDateString())->lockForUpdate()->exists()) {
                    $fail('This day already has sessions.');
                }
                $settings = app(OfficeHoursSessions::class)->settings();
                if (! $settings['saved']) {
                    $fail('Save your office hours first.');
                }
                $created = 0;
                foreach ($sessions as $session) {
                    [$start, $end] = $settings['times'][$session];
                    $slot = new Schedule(['date' => $date->toDateString(), 'start_time' => $start.':00', 'end_time' => $end.':00', 'capacity' => $settings['capacity']]);
                    if (! $slot->startsAfter($this->availability->now($now))) {
                        continue;
                    }
                    $slot->is_active = true;
                    $slot->save();
                    $this->audit->record($admin, $slot, 'created', [], $this->audit->values($slot));
                    $created++;
                }
                if ($created === 0) {
                    $fail('These sessions have already started.');
                }

                return $created;
            });
        } catch (UniqueConstraintViolationException) {
            $fail('This day already has sessions.');
        }
    }

    /**
     * Locks the slots residents could book in the range, so a booking that is checking these dates finishes first
     * (or sees this change). Dates outside the booking window cannot be booked, so they need no lock.
     */
    private function lockBookableSlots(CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        $today = $this->availability->today();
        $last = $this->availability->lastBookableDate();
        $from = $from->lt($today) ? $today : $from;
        $to = $to === null || $to->gt($last) ? $last : $to;
        if ($from->lte($to)) {
            Schedule::betweenDates($from->toDateString(), $to->toDateString())->lockForUpdate()->get(['id']);
        }
    }
}
