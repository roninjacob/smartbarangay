<?php

namespace App\View\Presenters;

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

    /** The full spoken label of a day cell. */
    public function cellLabel(array $info): string
    {
        return $info['date']->format('l, F j, Y').': '.$this->statusText($info)
            .($info['slots'] > 0 ? ', '.$info['booked'].' of '.$info['places'].' places booked, '.$this->sessionCount($info['slots']) : '')
            .($info['needsAction'] > 0 ? ', '.$info['needsAction'].' need action' : '').($info['isToday'] ? ', today' : '');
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

    /** Days with sessions, closures or bookings: the phone agenda. */
    public function agenda(): Collection
    {
        return collect($this->monthDays)->filter(fn (array $info) => $info['hasContent'] || $info['bookings'] > 0);
    }
}
