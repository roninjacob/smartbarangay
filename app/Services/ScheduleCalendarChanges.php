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
 * Palit ni admin sa appointment calendar: closures, open days, capacity ng araw, pagbukas ng hindi office day,
 * pag-on/off ng isang session, at same-day closing time. Bawat palit ay isang transaction na may lock ng admin at
 * ConfigurationAudit entry. Kina-cancel ng pagsara ang bookings (ClosedDayBookings) at hindi kailanman binubura ang
 * slots.
 */
class ScheduleCalendarChanges
{
    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ConfigurationAudit $audit,
        private readonly ClosedDayBookings $closedDays) {}

    /** @return array{closure: ScheduleClosure, cancelled: list<int>, kept: list<int>, notified: int} request numbers; kept = the office handles them */
    public function addClosure(User $admin, array $data, ?string $reviewed = null): array
    {
        return DB::transaction(function () use ($admin, $data, $reviewed): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $start = CarbonImmutable::parse($data['start_date'], 'Asia/Manila');
            $this->lockBookableSlots($start, isset($data['end_date']) ? CarbonImmutable::parse($data['end_date'], 'Asia/Manila') : null);
            $closure = new ScheduleClosure;
            $closure->forceFill([...$data, 'created_by' => $admin->id])->save();
            $result = $this->cancelClosed($admin, $this->availability->bookingsAffectedBy($closure), $reviewed);
            $this->audit->record($admin, $closure, 'created', [], [...$this->audit->values($closure), ...self::cancelledValues($result)]);

            return ['closure' => $closure, ...$result];
        });
    }

    /** Bookings na ma-cancel ng bagong closure at ang maiiwan kay admin. Walang binabago. */
    public function closureImpact(array $data): array
    {
        return $this->closedDays->plan($this->availability->bookingsAffectedBy((new ScheduleClosure)->forceFill($data)));
    }

    /** Pareho para sa open day na tatanggalin habang sakop ng lingguhang closure. */
    public function openDayImpact(ScheduleOpenDay $openDay): array
    {
        $date = $this->availability->day($openDay->date);
        $closesAgain = $date->gte($this->availability->today())
            && ScheduleClosure::overlapping($date, $date)->get()->contains(fn (ScheduleClosure $closure) => $closure->coversDate($date));

        return $this->closedDays->plan($closesAgain ? $this->availability->bookingsOn($date, $date) : new Collection);
    }

    /** Tinatanggal ang closure at nire-record sa audit. */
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

    /** Nagdadagdag ng open day at nire-record sa audit. */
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
     * Kapag tinanggal ang open day, puwedeng magsara ulit ang petsa, kaya kina-cancel ang bookings gaya ng bagong
     * closure.
     *
     * @return array{cancelled: list<int>, kept: list<int>, notified: int}
     */
    public function removeOpenDay(User $admin, ScheduleOpenDay $openDay, ?string $reviewed = null): array
    {
        return DB::transaction(function () use ($admin, $openDay, $reviewed): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $locked = ScheduleOpenDay::lockForUpdate()->findOrFail($openDay->id);
            $date = CarbonImmutable::parse($locked->date->toDateString(), 'Asia/Manila');
            $this->lockBookableSlots($date, $date);
            $old = $this->audit->values($locked);
            $locked->delete();
            $result = $this->cancelClosed($admin, $date->gte($this->availability->today()) ? $this->availability->bookingsOn($date, $date) : new Collection, $reviewed);
            $this->audit->record($admin, $locked, 'deleted', $old, self::cancelledValues($result));

            return $result;
        });
    }

    /**
     * Kailan nagsasara ang booking ngayong araw. Kapag walang naka-save na row, default ang gamit, kaya may luma at
     * bago pa rin sa log.
     */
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

    /** Detalye ng audit: sino ang na-cancel at sino pa ang hahawakan ng office. Kapag may naka-book lang. */
    private static function cancelledValues(array $result): array
    {
        return array_filter(['bookings_cancelled' => count($result['cancelled']), 'cancelled_requests' => $result['cancelled'],
            'kept_requests' => $result['kept'], 'residents_notified' => $result['notified']]);
    }

    /**
     * Kina-cancel ang bookings na talagang sarado na ang petsa (puwedeng mangibabaw ang open day sa lingguhang
     * closure). Ang mga pumili lang ng araw para kumuha ay pinapapili ng iba.
     *
     * @return array{cancelled: list<int>, kept: list<int>, notified: int}
     */
    private function cancelClosed(User $admin, Collection $bookings, ?string $reviewed): array
    {
        app(PickupPlans::class)->closeChosenDays();
        $dates = $bookings->map(fn (Reservation $booking) => $this->availability->day($booking->schedule->date));
        $reasons = $bookings->isEmpty() ? [] : $this->availability->closedDates($dates->min(), $dates->max());

        return $this->closedDays->cancel($admin, $bookings->filter(fn (Reservation $booking) => isset($reasons[$booking->schedule->date->toDateString()])), $reasons, $reviewed);
    }

    /**
     * Ino-on o ino-off ang isang session. Naiiwang bukas ang may booking; binibilang ang naka-book habang naka-lock.
     */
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
     * Sine-set ang capacity ng bawat session sa isang petsa. Hindi kailanman bababa sa active na bookings.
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
     * Binubuksan ang araw na hindi office day: ginagawa ang napiling sessions (oras at capacity ng office hours) bilang
     * gawang-kamay na slots, para hindi galawin ng daily office-hours run.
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
     * Nila-lock ang slots na puwedeng i-book sa range, para matapos muna ang booking na nagche-check ng mga petsang ito
     * (o makita nito ang palit). Hindi na kailangan ng lock sa labas ng booking window.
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
