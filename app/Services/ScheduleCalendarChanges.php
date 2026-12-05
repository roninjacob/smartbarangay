<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin changes to the appointment calendar: closures, open days and slot generation. Each change runs in one
 * transaction with the admin row lock and a ConfigurationAudit entry. Closing never cancels or edits bookings
 * and never deletes slots.
 */
class ScheduleCalendarChanges
{
    public function __construct(private readonly ScheduleAvailability $availability, private readonly ConfigurationAudit $audit) {}

    /** @return array{closure: ScheduleClosure, bookings: int} bookings = active requests on dates it now closes */
    public function addClosure(User $admin, array $data): array
    {
        return DB::transaction(function () use ($admin, $data): array {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $start = CarbonImmutable::parse($data['start_date'], 'Asia/Manila');
            $this->lockBookableSlots($start, isset($data['end_date']) ? CarbonImmutable::parse($data['end_date'], 'Asia/Manila') : null);
            $closure = new ScheduleClosure;
            $closure->forceFill([...$data, 'created_by' => $admin->id])->save();
            $this->audit->record($admin, $closure, 'created', [], $this->audit->values($closure));

            return ['closure' => $closure, 'bookings' => $this->availability->bookingsAffectedBy($closure)->count()];
        });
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

    /** Removing an open day can close the date again, so bookings on it are serialized like a new closure. */
    public function removeOpenDay(User $admin, ScheduleOpenDay $openDay): void
    {
        DB::transaction(function () use ($admin, $openDay): void {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $locked = ScheduleOpenDay::lockForUpdate()->findOrFail($openDay->id);
            $date = CarbonImmutable::parse($locked->date->toDateString(), 'Asia/Manila');
            $this->lockBookableSlots($date, $date);
            $old = $this->audit->values($locked);
            $locked->delete();
            $this->audit->record($admin, $locked, 'deleted', $old, []);
        });
    }

    /**
     * Creates one slot per time step on each chosen weekday in the range, skipping closed dates, slots that already
     * started and slots that already exist (same date, start and end).
     *
     * @return array{created: int, closed: int, existing: int, past: int} numbers of slots
     */
    public function generateSlots(User $admin, array $data, ?CarbonInterface $now = null): array
    {
        $now = $this->availability->now($now);
        $from = CarbonImmutable::parse($data['start_date'], 'Asia/Manila');
        $to = CarbonImmutable::parse($data['end_date'], 'Asia/Manila');
        $times = [];
        [$startHour, $startMinute] = array_map('intval', explode(':', $data['start_time']));
        [$endHour, $endMinute] = array_map('intval', explode(':', $data['end_time']));
        for ($minute = $startHour * 60 + $startMinute; $minute + $data['slot_minutes'] <= $endHour * 60 + $endMinute; $minute += $data['slot_minutes']) {
            $times[] = [sprintf('%02d:%02d:00', intdiv($minute, 60), $minute % 60),
                sprintf('%02d:%02d:00', intdiv($minute + $data['slot_minutes'], 60), ($minute + $data['slot_minutes']) % 60)];
        }
        try {
            return DB::transaction(function () use ($admin, $data, $now, $from, $to, $times): array {
                app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                $counts = ['created' => 0, 'closed' => 0, 'existing' => 0, 'past' => 0];
                $closed = $this->availability->closedDates($from, $to, true);
                $existing = Schedule::betweenDates($from->toDateString(), $to->toDateString())->lockForUpdate()
                    ->get(['date', 'start_time', 'end_time'])
                    ->mapWithKeys(fn (Schedule $slot) => [$slot->date->toDateString().' '.$slot->start_time.' '.$slot->end_time => true]);
                for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                    if (! in_array($date->dayOfWeek, $data['weekdays'], true)) {
                        continue;
                    }
                    $day = $date->toDateString();
                    foreach ($times as [$start, $end]) {
                        $slot = new Schedule(['date' => $day, 'start_time' => $start, 'end_time' => $end, 'capacity' => $data['capacity']]);
                        $skip = match (true) {
                            isset($closed[$day]) => 'closed',
                            ! $slot->startsAfter($now) => 'past',
                            $existing->has($day.' '.$start.' '.$end) => 'existing',
                            default => null,
                        };
                        if ($skip !== null) {
                            $counts[$skip]++;

                            continue;
                        }
                        $slot->is_active = true;
                        $slot->save();
                        $this->audit->record($admin, $slot, 'created', [], $this->audit->values($slot));
                        $counts['created']++;
                    }
                }

                return $counts;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['start_date' => 'Some of these slots were created at the same moment by another change. Please try again.'])
                ->errorBag('generate');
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
