<?php

namespace App\View\Presenters;

use App\Enums\SessionState;
use App\Models\OfficeHour;
use App\Models\Schedule;
use App\Services\ClosedDayBookings;
use Illuminate\Support\Collection;

/** Labels at links ng schedule calendar ni admin (grid cells, phone agenda, day panel). Walang query. */
final class ScheduleCalendarPresenter
{
    /** @param  array<string, array<string, mixed>>  $monthDays  ScheduleCalendar::month()['days'] */
    public function __construct(private readonly array $monthDays) {}

    public function dayUrl(string $date): string
    {
        return route('admin.schedules.calendar', ['month' => substr($date, 0, 7), 'date' => $date]).'#day-panel';
    }

    /** "Closed · Barangay Day", o status label lang. */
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

    /** Kung bakit hindi sumunod sa bagong office hours ang booked na araw; null sa ibang araw. */
    public function lockNote(array $info): ?string
    {
        return $info['keptTimes'] === [] ? null
            : 'Has bookings — keeps '.implode(' and ', $info['keptTimes']).'. To change this day, use Close this day.';
    }

    /** "Special hours on this day" para sa session na iba ang oras sa office hours. */
    public function specialHours(Schedule $slot): ?string
    {
        return $slot->hasSpecialHours() ? OfficeHour::SPECIAL_HOURS_LABEL : null;
    }

    /**
     * Kung bakit hindi mapapatay ang session, o null kapag walang naka-book o naka-off na.
     *
     * @param  array{schedule: Schedule, booked: Collection}  $row  {@see ScheduleCalendar::daySlots()}
     */
    public function turnOffLock(array $row): ?string
    {
        return $this->canToggle($row) && $row['schedule']->is_active && $row['booked']->isNotEmpty() ? Schedule::bookedLockMessage($row['booked']->count()) : null;
    }

    /** Ano ang mangyayari sa bookings kapag isinara ang araw, sa ilalim ng reason field. */
    public function closingNote(array $info): string
    {
        $count = $info['bookings'];

        return $count === 0 ? 'No active bookings on this day.'
            : $count.' active '.($count === 1 ? 'booking' : 'bookings').'. Unless already paid or checked in, '.($count === 1 ? 'it' : 'they')
                .' will be cancelled and the '.($count === 1 ? 'resident' : 'residents').' will read this reason (at least '.ClosedDayBookings::MIN_REASON.' characters).';
    }

    /**
     * Kailangan ng "Turn on" ang session na hindi pa nagsisimula; ang "Turn off" ay session na puwede pang i-book.
     * Naka-stop na ang booked na session sa saradong araw.
     */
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

    /** "2/20 booked · 18 left"; walang kahulugan ang bakante kapag sarado na ang booking ngayong araw. */
    public function bookedCount(array $row): string
    {
        return $row['booked']->count().'/'.$row['schedule']->capacity.' booked'.($row['started'] && ! $row['bookable'] ? '' : ' · '.$row['remaining'].' left');
    }

    /** "1 open · 1 in progress", ayon sa order ng SessionState. */
    public function sessionSummary(array $rows): string
    {
        $counts = collect($rows)->countBy(fn (array $row) => $row['state']->value);

        return collect(SessionState::cases())->filter(fn (SessionState $state) => $counts->has($state->value))
            ->map(fn (SessionState $state) => $counts[$state->value].' '.$state->countLabel())->implode(' · ');
    }

    /** Sessions na mahalaga pa ang capacity: yung puwedeng i-book ng residents. */
    public function capacityRows(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row) => $row['bookable']));
    }

    /** Buong label ng day cell para sa screen reader. */
    public function cellLabel(array $info): string
    {
        return $info['date']->format('l, F j, Y').': '.$this->statusText($info)
            .($info['slots'] > 0 ? ', '.$info['booked'].' of '.$info['places'].' places booked, '.$this->sessionCount($info['slots']) : '')
            .($info['needsAction'] > 0 ? ', '.$info['needsAction'].' need action' : '').($info['keptTimes'] !== [] ? ', keeps its old times' : '').($info['isToday'] ? ', today' : '');
    }

    /** "Morning · 8:00 AM – 12:00 PM", o oras lang para sa gawang-kamay na slot. */
    public function slotLabel(Schedule $slot): string
    {
        return ($slot->sessionName() ? $slot->sessionName().' · ' : '').$slot->timeRange();
    }

    /** Bahagi ng araw na naka-book, 0–100, para sa fill bar ng cell. */
    public function fill(array $info): int
    {
        return $info['places'] > 0 ? (int) min(100, round($info['booked'] * 100 / $info['places'])) : 0;
    }

    /** Bahagi ng isang session na naka-book, 0–100, para sa bar sa day panel. */
    public function slotFill(array $row): int
    {
        return (int) min(100, round($row['booked']->count() * 100 / max(1, $row['schedule']->capacity)));
    }

    /**
     * Apat na numbers ng ipinapakitang buwan, galing sa parehong day totals ng grid.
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

    /** Mga araw na may sessions, closures o bookings: ang phone agenda. */
    public function agenda(): Collection
    {
        return collect($this->monthDays)->filter(fn (array $info) => $info['hasContent'] || $info['bookings'] > 0);
    }
}
