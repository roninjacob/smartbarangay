<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\OfficeHour;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Office hours (set once) and the sessions they create: one Schedule row (source office_hours) per open
 * session from today through the last bookable date. Closed dates, dates with a slot made by hand and
 * sessions that already started are skipped. Sessions with any request are never removed and their times
 * never change; one the office no longer offers is turned off instead. Closing a day never touches sessions
 * or bookings.
 */
class OfficeHoursSessions
{
    public const AUDIT_ACTION = 'synced_office_hours_sessions';

    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ConfigurationAudit $audit,
        private readonly ScheduleChangeNotices $notices) {}

    /**
     * Saves the weekly office hours (one audit entry per changed row), then updates future sessions to match.
     *
     * @param  list<array{weekday: int, session: string, start_time: string, end_time: string, capacity: int}>  $rows
     * @return array{created: int, updated: int, removed: int, kept: int, turned_off: int, old_times: int, notified: int, open: int}
     */
    public function save(User $admin, array $rows, ?CarbonInterface $now = null): array
    {
        return $this->guarded('officeHours', fn () => DB::transaction(function () use ($admin, $rows, $now): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $existing = OfficeHour::lockForUpdate()->get()->keyBy(fn (OfficeHour $hour) => $hour->weekday.'-'.$hour->session);
            $kept = [];
            foreach ($rows as $row) {
                $key = $row['weekday'].'-'.$row['session'];
                $kept[$key] = true;
                $hour = $existing[$key] ?? new OfficeHour;
                $old = $hour->exists ? $this->audit->values($hour) : [];
                $hour->forceFill($row);
                if ($hour->exists && ! $hour->isDirty()) {
                    continue;
                }
                $operation = $hour->exists ? 'updated' : 'created';
                $hour->save();
                $this->audit->record($admin, $hour, $operation, $old, $this->audit->values($hour));
            }
            foreach ($existing as $key => $hour) {
                if (! isset($kept[$key])) {
                    $old = $this->audit->values($hour);
                    $hour->delete();
                    $this->audit->record($admin, $hour, 'deleted', $old, []);
                }
            }
            $turnedOff = [];
            $counts = $this->sync($this->availability->now($now), true, $turnedOff);
            $notified = $turnedOff === [] ? 0 : $this->notices->notify(Reservation::onSchedules($turnedOff)->get(), false);
            $this->recordRun($admin, [...$counts, ...ScheduleCalendarChanges::notifiedValue($notified)]);

            return [...$counts, 'notified' => $notified, 'open' => $this->openSessionCount($now)];
        }));
    }

    /**
     * Creates the missing sessions for the rolling window (the daily command, and after a day is reopened).
     * Existing sessions are left as they are (a turned-off one stays off), so the run is idempotent.
     *
     * @return array{created: int, updated: int, removed: int, kept: int, turned_off: int, old_times: int}
     */
    public function fill(?User $admin = null, ?CarbonInterface $now = null): array
    {
        return $this->guarded('schedule', fn () => DB::transaction(function () use ($admin, $now): array {
            if ($admin) {
                app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            }
            $counts = $this->sync($this->availability->now($now), false);
            if ($admin && $counts['created'] > 0) {
                $this->recordRun($admin, $counts);
            }

            return $counts;
        }));
    }

    /** Active sessions residents can still book in the window, leaving out closed dates. */
    public function openSessionCount(?CarbonInterface $now = null): int
    {
        $now = $this->availability->now($now);
        $last = $this->availability->lastBookableDate($now);

        return Schedule::active()->acceptingBookings(BarangaySetting::sameDayBooking(), $now)->withinBookingWindow($last)
            ->excludingDates(array_keys($this->availability->closedDates($this->availability->today($now), $last)))->count();
    }

    /**
     * The office hours for the form: saved values, or the suggested defaults when nothing is saved yet.
     *
     * @return array{saved: bool, times: array<string, array{0: string, 1: string}>, capacity: int, days: array<int, array{open: bool, morning: bool, afternoon: bool, capacity: ?int}>}
     */
    public function settings(): array
    {
        $hours = OfficeHour::ordered()->get();
        if ($hours->isEmpty()) {
            return ['saved' => false, 'times' => OfficeHour::DEFAULT_TIMES, 'capacity' => OfficeHour::DEFAULT_CAPACITY,
                'days' => collect(OfficeHour::WEEK)->map(fn ($name, $day) => ['open' => in_array($day, OfficeHour::DEFAULT_WEEKDAYS, true),
                    'morning' => true, 'afternoon' => true, 'capacity' => null])->all()];
        }
        // The most used number; on a tie the smaller one (the sort is stable).
        $capacity = (int) $hours->countBy('capacity')->sortKeys()->sortDesc()->keys()->first();
        $times = [];
        foreach (OfficeHour::SESSIONS as $session => $label) {
            $hour = $hours->firstWhere('session', $session);
            $times[$session] = $hour ? [substr($hour->start_time, 0, 5), substr($hour->end_time, 0, 5)] : OfficeHour::DEFAULT_TIMES[$session];
        }
        $days = collect(OfficeHour::WEEK)->map(function ($name, $day) use ($hours, $capacity) {
            $rows = $hours->where('weekday', $day);
            $dayCapacity = $rows->max('capacity');

            return ['open' => $rows->isNotEmpty(), 'morning' => $rows->contains('session', OfficeHour::MORNING),
                'afternoon' => $rows->contains('session', OfficeHour::AFTERNOON),
                'capacity' => $dayCapacity !== null && $dayCapacity !== $capacity ? $dayCapacity : null];
        })->all();

        return ['saved' => true, 'times' => $times, 'capacity' => $capacity, 'days' => $days];
    }

    /**
     * The saved sessions the office offers on at least one day, with the shared times and the length in minutes.
     *
     * @param  ?array  $settings  settings(), when it is already loaded
     * @return list<array{name: string, start: string, end: string, time: string, length: int}>
     */
    public function offeredSessions(?array $settings = null): array
    {
        $settings ??= $this->settings();
        $sessions = [];
        foreach ($settings['saved'] ? OfficeHour::SESSIONS : [] as $session => $name) {
            if (collect($settings['days'])->contains(fn (array $day) => $day['open'] && $day[$session])) {
                [$start, $end] = $settings['times'][$session];
                $sessions[] = ['name' => $name, 'start' => $start, 'end' => $end, 'time' => Schedule::formatRange($start, $end),
                    'length' => (int) CarbonImmutable::parse($start)->diffInMinutes(CarbonImmutable::parse($end))];
            }
        }

        return $sessions;
    }

    /** One line, for example "Mon–Fri · Morning 8:00–12:00 · Afternoon 1:00–5:00 · 20 per session". */
    public function summary(array $settings): string
    {
        $open = array_keys(array_filter($settings['days'], fn (array $day) => $day['open']));
        $runs = [];
        foreach (array_keys(OfficeHour::WEEK) as $day) {
            if (in_array($day, $open, true)) {
                $last = array_key_last($runs);
                if ($last !== null && end($runs[$last]) === $this->previousDay($day)) {
                    $runs[$last][] = $day;
                } else {
                    $runs[] = [$day];
                }
            }
        }
        $short = fn (int $day) => substr(OfficeHour::WEEK[$day], 0, 3);
        $days = implode(', ', array_map(fn (array $run) => count($run) > 2 ? $short($run[0]).'–'.$short(end($run)) : implode(', ', array_map($short, $run)), $runs));
        $parts = [$days];
        foreach (OfficeHour::SESSIONS as $session => $label) {
            if (collect($settings['days'])->contains(fn (array $day) => $day['open'] && $day[$session])) {
                [$start, $end] = $settings['times'][$session];
                $parts[] = $label.' '.CarbonImmutable::createFromFormat('H:i', $start)->format('g:i').'–'.CarbonImmutable::createFromFormat('H:i', $end)->format('g:i');
            }
        }
        $parts[] = $settings['capacity'].' per session';

        return implode(' · ', $parts);
    }

    /**
     * Shared by save() and fill(). Call inside a transaction. On a closed date or a date with a slot made by
     * hand nothing is created or changed. With $reconcile, future sessions without any request are updated
     * or removed to match; booked ones keep their times and their capacity never drops below active bookings,
     * and a booked one the office no longer offers is turned off (kept, no new bookings).
     *
     * @param  list<int>  $turnedOff  ids of the booked sessions this run turned off
     * @return array{created: int, updated: int, removed: int, kept: int, turned_off: int, old_times: int}
     */
    private function sync(CarbonImmutable $now, bool $reconcile, array &$turnedOff = []): array
    {
        $today = $this->availability->today($now);
        $last = $this->availability->lastBookableDate($now);
        $hours = OfficeHour::query()->sharedLock()->get()->groupBy('weekday');
        $closed = $this->availability->closedDates($today, $last, true);
        $slotsByDate = Schedule::betweenDates($today->toDateString(), $last->toDateString())->lockForUpdate()
            ->withCount(['reservations', 'occupiedReservations'])->get()
            ->groupBy(fn (Schedule $slot) => $slot->date->toDateString());
        $counts = ['created' => 0, 'updated' => 0, 'removed' => 0, 'kept' => 0, 'turned_off' => 0, 'old_times' => 0];
        for ($date = $today; $date->lte($last); $date = $date->addDay()) {
            $key = $date->toDateString();
            $slots = $slotsByDate[$key] ?? collect();
            if (isset($closed[$key]) || $slots->contains(fn (Schedule $slot) => $slot->source === null)) {
                continue;
            }
            $sessions = $slots->keyBy(fn (Schedule $slot) => OfficeHour::sessionOf($slot->start_time));
            $wanted = ($hours[$date->dayOfWeek] ?? collect())->keyBy('session');
            foreach (array_keys(OfficeHour::SESSIONS) as $session) {
                $this->syncSession($key, $sessions[$session] ?? null, $wanted[$session] ?? null, $now, $reconcile, $counts, $turnedOff);
            }
        }

        return $counts;
    }

    private function syncSession(string $date, ?Schedule $slot, ?OfficeHour $hour, CarbonImmutable $now, bool $reconcile, array &$counts, array &$turnedOff): void
    {
        if ($slot === null) {
            if ($hour === null) {
                return;
            }
            $slot = new Schedule(['date' => $date, 'start_time' => $hour->start_time, 'end_time' => $hour->end_time, 'capacity' => $hour->capacity]);
            if ($slot->startsAfter($now)) {
                $slot->forceFill(['is_active' => true, 'source' => Schedule::SOURCE_OFFICE_HOURS])->save();
                $counts['created']++;
            }

            return;
        }
        if (! $reconcile || ! $slot->startsAfter($now)) {
            return;
        }
        if ($slot->reservations_count > 0) {
            if ($hour === null) {
                // The office no longer offers this session: keep it and its requests, but take no new bookings.
                $counts['kept']++;
                if ($slot->is_active) {
                    $slot->forceFill(['is_active' => false])->save();
                    $counts['turned_off']++;
                    $turnedOff[] = $slot->id;
                }

                return;
            }
            if ($hour->start_time !== $slot->start_time || $hour->end_time !== $slot->end_time) {
                // Residents already booked these times, so they stay.
                $counts['kept']++;
                $counts['old_times']++;
            }
            $capacity = max($hour->capacity, $slot->occupied_reservations_count);
            if ($capacity !== $slot->capacity) {
                $slot->forceFill(['capacity' => $capacity])->save();
                $counts['updated']++;
            }

            return;
        }
        if ($hour === null) {
            $slot->delete();
            $counts['removed']++;

            return;
        }
        $slot->forceFill(['start_time' => $hour->start_time, 'end_time' => $hour->end_time, 'capacity' => $hour->capacity]);
        if ($slot->isDirty()) {
            $slot->save();
            $counts['updated']++;
        }
    }

    /** One summary audit entry per admin-triggered run (audit_logs needs an admin; the daily command only reports its counts). */
    private function recordRun(User $admin, array $counts): void
    {
        app(ActivityRecorder::class)->record(self::AUDIT_ACTION, $admin->id, 0, [], $counts);
    }

    private function previousDay(int $day): int
    {
        return $day === 0 ? 6 : $day - 1;
    }

    private function guarded(string $bag, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['office_hours' => 'Some sessions were changed at the same moment by another change. Please try again.'])->errorBag($bag);
        }
    }
}
