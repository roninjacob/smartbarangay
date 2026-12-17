<?php

namespace App\View\Presenters;

use App\Enums\SessionState;
use App\Models\OfficeHour;
use App\Models\Schedule;
use App\Services\ClosedDayBookings;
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
        return $this->canToggle($row) && $row['schedule']->is_active && $row['booked']->isNotEmpty() ? Schedule::bookedLockMessage($row['booked']->count()) : null;
    }

    /** What closing the day does to its bookings, under the reason field. */
    public function closingNote(array $info): string
    {
        $count = $info['bookings'];

        return $count === 0 ? 'No active bookings on this day.'
            : $count.' active '.($count === 1 ? 'booking' : 'bookings').'. Unless already paid or checked in, '.($count === 1 ? 'it' : 'they')
                .' will be cancelled and the '.($count === 1 ? 'resident' : 'residents').' will read this reason (at least '.ClosedDayBookings::MIN_REASON.' characters).';
    }

    /** "Turn on" needs a session that has not started; "Turn off" one that residents can still book. A booked session on a closed day is already stopped. */
    public function canToggle(array $row): bool
    {
        if ($row['state'] === SessionState::DayClosed && $row['booked']->isNotEmpty()) {
            return false;
        }

        return $row['schedule']->is_active ? $row['bookable'] : ! $row['started'];
    }

    /** "Booking for today closed at 8:00 AM." */
    public function closedNote(array $row): ?string
    {
        return $row['closedAt'] ? 'Booking for today closed at '.$row['closedAt']->format('g:i A').'.' : null;
    }

    /** "2/20 booked · 18 left"; places left mean nothing once booking for today has closed. */
    public function bookedCount(array $row): string
    {
        return $row['booked']->count().'/'.$row['schedule']->capacity.' booked'.($row['started'] && ! $row['bookable'] ? '' : ' · '.$row['remaining'].' left');
    }

    /** "1 open · 1 in progress", in the order of SessionState. */
    public function sessionSummary(array $rows): string
    {
        $counts = collect($rows)->countBy(fn (array $row) => $row['state']->value);

        return collect(SessionState::cases())->filter(fn (SessionState $state) => $counts->has($state->value))
            ->map(fn (SessionState $state) => $counts[$state->value].' '.$state->countLabel())->implode(' · ');
    }

    /** Sessions whose capacity still matters: the ones residents can book. */
    public function capacityRows(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row) => $row['bookable']));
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
