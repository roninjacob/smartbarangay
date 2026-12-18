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
 * Office hours (isang beses sine-set) at ang sessions na ginagawa nito: isang Schedule row (source office_hours) bawat
 * bukas na session mula ngayon hanggang huling petsang puwedeng i-book. Nilalaktawan ang petsang may gawang-kamay na
 * slot at sessions na nagsimula na, at walang dinadagdag sa saradong petsa. Ang session na may active na bookings ay
 * laging naiiwang bukas sa oras nito ("Special hours on this day"). Hindi binubura ang session na may kahit anong
 * request. Ang pagsara ng araw ay hindi gumagalaw sa sessions o bookings.
 */
class OfficeHoursSessions
{
    public const AUDIT_ACTION = 'synced_office_hours_sessions';

    public function __construct(
        private readonly ScheduleAvailability $availability, private readonly ConfigurationAudit $audit) {}

    /**
     * Sine-save ang lingguhang office hours (isang audit entry bawat nagbagong row), tapos ina-update ang susunod na
     * sessions.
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
     * Mga araw na maiiwan ang sessions kapag sine-save ang office hours na ito. Walang binabago; parehong rules ng
     * sync().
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
            // Walang bumibisita sa saradong araw, kaya hindi kasama sa tanong.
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
     * Ginagawa ang kulang na sessions sa rolling window (daily command, at pagkatapos buksan ulit ang araw). Hindi
     * ginagalaw ang existing (nananatiling off ang pinatay), kaya ligtas ulitin.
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

    /** Query: active na sessions na puwede pang i-book ng residents sa window, maliban sa saradong petsa. */
    public function openSessionCount(?CarbonInterface $now = null): int
    {
        $now = $this->availability->now($now);
        $last = $this->availability->lastBookableDate($now);

        return Schedule::active()->acceptingBookings(BarangaySetting::sameDayBooking(), $now)->withinBookingWindow($last)
            ->excludingDates(array_keys($this->availability->closedDates($this->availability->today($now), $last)))->count();
    }

    /**
     * Office hours para sa form: naka-save na values, o suggested defaults kapag wala pa.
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
        // Pinakamadalas na number; kapag tabla, ang mas maliit.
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
     * Naka-save na sessions na inaalok sa kahit isang araw, kasama ang oras at haba sa minutes.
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

    /** Isang linya, halimbawa "Monâ€“Fri Â· Morning 8:00â€“12:00 Â· Afternoon 1:00â€“5:00 Â· 20 per session". */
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
     * Ginagamit ng save() at fill(). Tawagin sa loob ng transaction. Walang ginagawa o binabago sa petsang may
     * gawang-kamay na slot, at walang ginagawa sa saradong petsa. Kapag $reconcile, ina-update o binubura ang susunod
     * na sessions na walang request, pati sa saradong petsa, para tama ang oras kapag binuksan ulit. Ang may booking ay
     * naiiwan sa oras nito, bukas, at hindi bababa ang capacity sa active na bookings.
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
     * Mga araw na hawak ng office hours mula ngayon hanggang huling petsang puwedeng i-book; hindi kasama ang may
     * gawang-kamay na slot. Naka-key ang sessions sa morning/afternoon at naka-load ang status ng requests nila.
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
                // May darating na residents, kaya naiiwan ang session.
                $counts['old_times']++;
            } elseif ($slot->is_active) {
                // Tapos o cancelled lang ang requests: naiiwan ang row para sa records pero hindi na mabu-book.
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
                // May naka-book na sa oras na ito, kaya naiiwan.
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

    /**
     * Isang summary audit entry bawat run na pinindot ni admin (kailangan ng admin ang audit_logs; bilang lang ang
     * ipinapakita ng daily command).
     */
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
