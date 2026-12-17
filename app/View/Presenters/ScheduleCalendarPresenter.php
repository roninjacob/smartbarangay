<?php

namespace App\View\Presenters;

use App\Models\OfficeHour;
use App\Models\Schedule;
use Illuminate\Support\Collection;

/** Labels and links for the Admin schedule calendar (grid cells, phone agenda, day panel). It runs no queries. */
final class ScheduleCalendarPresenter
{
    /** @param  array<string, array<string, mixed>>  $monthDays  ScheduleCalendar::month()['days'] */
    public function __construct(private readonly array $monthDays) {}

    public function dayUrl(string $date): string
    {
        return route('admin.schedules.calendar', ['month' => substr($date, 0, 7), 'date' => $date]).'#day-panel';
    }

    /** "Closed · Barangay Day", or just the status label. */
    public function statusText(array $info): string
    {
        return $info['label'].($info['reason'] !== null ? ' · '.$info['reason'] : '');
    }

    public function places(array $info): string
    {
        return $info['booked'].'/'.$info['places'].' booked';
    }

    public function sessionCount(int $count): string
    {
        return $count.' '.($count === 1 ? 'session' : 'sessions');
    }

    /** Why a booked day did not follow the new office hours; null for every other day. */
    public function lockNote(array $info): ?string
    {
        return $info['keptTimes'] === [] ? null
            : 'Has bookings — keeps '.implode(' and ', $info['keptTimes']).'. To change this day, use Close this day.';
    }

    /** "Special hours on this day" for a session on other times than the office hours. */
    public function specialHours(Schedule $slot): ?string
    {
        return $slot->hasSpecialHours() ? OfficeHour::SPECIAL_HOURS_LABEL : null;
    }

    /**
     * Why this session cannot be turned off, or null when nobody is booked or it is already off.
     *
     * @param  array{schedule: Schedule, booked: Collection}  $row  {@see ScheduleCalendar::daySlots()}
     */
    public function turnOffLock(array $row): ?string
    {
        return $row['schedule']->is_active && $row['booked']->isNotEmpty() ? Schedule::bookedLockMessage($row['booked']->count()) : null;
    }

    /** The full spoken label of a day cell. */
    public function cellLabel(array $info): string
    {
        return $info['date']->format('l, F j, Y').': '.$this->statusText($info)
            .($info['slots'] > 0 ? ', '.$info['booked'].' of '.$info['places'].' places booked, '.$this->sessionCount($info['slots']) : '')
            .($info['needsAction'] > 0 ? ', '.$info['needsAction'].' need action' : '').($info['keptTimes'] !== [] ? ', keeps its old times' : '').($info['isToday'] ? ', today' : '');
    }

    /** "Morning · 8:00 AM – 12:00 PM", or the time range for a slot made by hand. */
    public function slotLabel(Schedule $slot): string
    {
        return ($slot->sessionName() ? $slot->sessionName().' · ' : '').$slot->timeRange();
    }

    /** Booked share of a day, 0–100, for the cell's fill bar. */
    public function fill(array $info): int
    {
        return $info['places'] > 0 ? (int) min(100, round($info['booked'] * 100 / $info['places'])) : 0;
    }

    /** Booked share of one session, 0–100, for its bar in the day panel. */
    public function slotFill(array $row): int
    {
        return (int) min(100, round($row['booked']->count() * 100 / max(1, $row['schedule']->capacity)));
    }

    /**
     * The shown month in four numbers, from the same day totals as the grid.
     *
     * @return list<array{label: string, value: int, icon: string, tone: string, note: string}>
     */
    public function monthStats(): array
    {
        $days = collect($this->monthDays);
        $open = $days->filter(fn (array $info) => $info['slots'] > 0 && $info['reason'] === null);

        return [
            ['label' => 'Booked', 'value' => $days->sum('bookings'), 'icon' => 'users', 'tone' => 'approved', 'note' => 'Residents with a slot this month'],
            ['label' => 'Places left', 'value' => $open->reject(fn (array $info) => $info['isPast'])->sum(fn (array $info) => max(0, $info['places'] - $info['booked'])),
                'icon' => 'check-circle', 'tone' => 'completed', 'note' => 'On open days not yet past'],
            ['label' => 'Open days', 'value' => $open->count(), 'icon' => 'calendar', 'tone' => 'pending', 'note' => 'Days with at least one session'],
            ['label' => 'Closed days', 'value' => $days->filter(fn (array $info) => $info['reason'] !== null)->count(), 'icon' => 'ban', 'tone' => 'cancelled', 'note' => 'Holidays and weekly closures'],
        ];
    }

    /** Days with sessions, closures or bookings: the phone agenda. */
    public function agenda(): Collection
    {
        return collect($this->monthDays)->filter(fn (array $info) => $info['hasContent'] || $info['bookings'] > 0);
    }
}
