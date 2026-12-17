<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\OfficeHour;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Office hours (set once) and the sessions they create: one Schedule row (source office_hours) per open
 * session from today through the last bookable date. Dates with a slot made by hand and sessions that already
 * started are skipped, and nothing is added on a closed date. A session with active bookings always stays on with
 * its times ("Special hours on this day"), even when the office no longer offers it. Sessions with any request are
 * never removed. Closing a day never touches sessions or bookings.
 */
class OfficeHoursSessions
{
    public const AUDIT_ACTION = 'synced_office_hours_sessions';

    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ConfigurationAudit $audit) {}

    /**
     * Saves the weekly office hours (one audit entry per changed row), then updates future sessions to match.
     *
     * @param  list<array{weekday: int, session: string, start_time: string, end_time: string, capacity: int}>  $rows
     * @return array{created: int, updated: int, removed: int, kept: int, turned_off: int, old_times: int, locked_days: int, open: int}
     */
    public function save(User $admin, array $rows, ?CarbonInterface $now = null): array
    {
        return $this->guarded('officeHours', fn () => DB::transaction(function () use ($admin, $rows, $now): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $before = $this->summaryOrNull();
            $existing = OfficeHour::lockForUpdate()->get()->keyBy(fn (OfficeHour $hour) => $hour->weekday.'-'.$hour->session);
            $kept = $added = [];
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
                $added[$key] = ! $hour->exists;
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
            $counts = $this->sync($this->availability->now($now), true, array_filter($added));
            $this->recordRun($admin, ['office_hours' => $this->summaryOrNull(), ...$counts], ['office_hours' => $before]);

            return [...$counts, 'open' => $this->openSessionCount($now)];
        }));
    }

    /**
     * Days that would keep their sessions when these office hours are saved. Changes nothing; it follows the same
     * rules as sync(): requests keep the times they were booked for, and a booked session stays on even when the
     * office no longer offers it.
     *
     * @param  list<array{weekday: int, session: string, start_time: string, end_time: string, capacity: int}>  $rows
     * @return array{times: list<array{name: string, old: ?string, new: ?string}>, locked: list<array>}
     */
    public function impact(array $rows, ?CarbonInterface $now = null): array
    {
        $now = $this->availability->now($now);
        $wanted = collect($rows);
        $current = collect($this->offeredSessions())->keyBy('name');
        $times = [];
        foreach (OfficeHour::SESSIONS as $session => $name) {
            $row = $wanted->firstWhere('session', $session);
            $old = $current[$name]['time'] ?? null;
            $new = $row ? Schedule::formatRange($row['start_time'], $row['end_time']) : null;
            if ($old !== $new) {
                $times[] = ['name' => $name, 'old' => $old, 'new' => $new];
            }
        }
        $locked = [];
        $byDay = $wanted->keyBy(fn (array $row) => $row['weekday'].'-'.$row['session']);
        foreach ($this->managedDays($now) as $key => ['sessions' => $sessions, 'closed' => $closed]) {
            // Nobody visits on a closed day, so it is not part of the question.
            if ($closed) {
                continue;
            }
            $date = CarbonImmutable::parse($key, 'Asia/Manila');
            foreach (OfficeHour::SESSIONS as $session => $name) {
                $slot = $sessions[$session] ?? null;
                if ($slot === null || $slot->reservations->isEmpty() || ! $slot->startsAfter($now)) {
                    continue;
                }
                $row = $byDay[$date->dayOfWeek.'-'.$session] ?? null;
                $booked = $slot->loadedOccupancy();
                if ($row === null ? $booked > 0 && $slot->is_active : ! $slot->hasTimes($row['start_time'], $row['end_time'])) {
                    $locked[] = ['date' => $date, 'session' => $name, 'time' => $slot->timeRange(), 'booked' => $booked];
                }
            }
        }

        return ['times' => $times, 'locked' => $locked];
    }

    /**
     * Creates the missing sessions for the rolling window (the daily command, and after a day is reopened).
     * Existing sessions are left as they are (a turned-off one stays off), so the run is idempotent.
     *
     * @return array{created: int, updated: int, removed: int, kept: int, turned_off: int, old_times: int, locked_days: int}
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
     * Shared by save() and fill(). Call inside a transaction. On a date with a slot made by hand nothing is created
     * or changed, and on a closed date nothing is created. With $reconcile, future sessions without any request are
     * updated or removed to match, on closed dates too, so a reopened day has the right hours. Booked ones keep their
     * times, stay on and their capacity never drops below active bookings.
     *
     * @param  array<string, bool>  $added  "weekday-session" of the sessions the office did not offer before this save
     * @return array{created: int, updated: int, removed: int, kept: int, turned_off: int, old_times: int, locked_days: int}
     */
    private function sync(CarbonImmutable $now, bool $reconcile, array $added = []): array
    {
        $hours = OfficeHour::query()->sharedLock()->get()->groupBy('weekday');
        $counts = ['created' => 0, 'updated' => 0, 'removed' => 0, 'kept' => 0, 'turned_off' => 0, 'old_times' => 0, 'locked_days' => 0];
        foreach ($this->managedDays($now, true) as $key => ['sessions' => $sessions, 'closed' => $closed]) {
            $weekday = CarbonImmutable::parse($key, 'Asia/Manila')->dayOfWeek;
            $wanted = ($hours[$weekday] ?? collect())->keyBy('session');
            $keptBefore = $counts['old_times'];
            foreach (array_keys(OfficeHour::SESSIONS) as $session) {
                $hour = $wanted[$session] ?? null;
                if ($slot = $sessions[$session] ?? null) {
                    if ($reconcile && $slot->startsAfter($now)) {
                        $this->reconcile($slot, $hour, isset($added[$weekday.'-'.$session]), $counts);
                    }
                } elseif ($hour && ! $closed) {
                    $this->create($key, $hour, $now, $counts);
                }
            }
            if ($closed) {
                $counts['old_times'] = $keptBefore;
            }
            $counts['locked_days'] += $counts['old_times'] > $keptBefore ? 1 : 0;
        }

        return $counts;
    }

    /**
     * The days office hours manage, from today through the last bookable date: days with a slot made by hand are
     * left out. Sessions are keyed by morning/afternoon and have the statuses of their requests loaded.
     *
     * @return array<string, array{sessions: Collection<string, Schedule>, closed: bool}>
     */
    private function managedDays(CarbonImmutable $now, bool $lock = false): array
    {
        $today = $this->availability->today($now);
        $last = $this->availability->lastBookableDate($now);
        $closed = $this->availability->closedDates($today, $last, $lock);
        $slotsByDate = Schedule::betweenDates($today->toDateString(), $last->toDateString())
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->withRequestStatuses($lock)->get()
            ->groupBy(fn (Schedule $slot) => $slot->date->toDateString());
        $days = [];
        for ($date = $today; $date->lte($last); $date = $date->addDay()) {
            $key = $date->toDateString();
            $slots = $slotsByDate[$key] ?? collect();
            if (! $slots->contains(fn (Schedule $slot) => $slot->source === null)) {
                $days[$key] = ['sessions' => $slots->keyBy(fn (Schedule $slot) => OfficeHour::sessionOf($slot->start_time)), 'closed' => isset($closed[$key])];
            }
        }

        return $days;
    }

    private function create(string $date, OfficeHour $hour, CarbonImmutable $now, array &$counts): void
    {
        $slot = new Schedule(['date' => $date, 'start_time' => $hour->start_time, 'end_time' => $hour->end_time, 'capacity' => $hour->capacity]);
        if ($slot->startsAfter($now)) {
            $slot->forceFill(['is_active' => true, 'source' => Schedule::SOURCE_OFFICE_HOURS])->save();
            $counts['created']++;
        }
    }

    /** @param  bool  $added  the office starts offering this session again, so a kept one that was turned off opens */
    private function reconcile(Schedule $slot, ?OfficeHour $hour, bool $added, array &$counts): void
    {
        $booked = $slot->loadedOccupancy();
        $hasRequests = $slot->reservations->isNotEmpty();
        if ($hour === null) {
            if (! $hasRequests) {
                $slot->delete();
                $counts['removed']++;

                return;
            }
            $counts['kept']++;
            if ($booked > 0 && $slot->is_active) {
                // Residents are coming, so the session stays on as it is.
                $counts['old_times']++;
            } elseif ($slot->is_active) {
                // Only finished or cancelled requests: the row stays for the records, but nobody can book it.
                $slot->forceFill(['is_active' => false])->save();
                $counts['turned_off']++;
            }

            return;
        }
        $slot->capacity = max($hour->capacity, $booked);
        if ($added) {
            $slot->is_active = true;
        }
        if (! $slot->hasTimes($hour->start_time, $hour->end_time)) {
            if ($hasRequests) {
                // Residents already booked these times, so they stay.
                $counts['kept']++;
                $counts['old_times']++;
            } else {
                $slot->forceFill(['start_time' => $hour->start_time, 'end_time' => $hour->end_time]);
            }
        }
        if ($slot->isDirty()) {
            $slot->save();
            $counts['updated']++;
        }
    }

    /** One summary audit entry per admin-triggered run (audit_logs needs an admin; the daily command only reports its counts). */
    private function recordRun(User $admin, array $new, array $old = []): void
    {
        app(ActivityRecorder::class)->record(self::AUDIT_ACTION, $admin->id, 0, $old, $new);
    }

    private function summaryOrNull(): ?string
    {
        $settings = $this->settings();

        return $settings['saved'] ? $this->summary($settings) : null;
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
