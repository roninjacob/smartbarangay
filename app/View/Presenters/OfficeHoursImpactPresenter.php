<?php

namespace App\View\Presenters;

use App\Services\OfficeHoursSessions;

/** The words of the office hours confirm dialog, from OfficeHoursSessions::impact(). It runs no queries. */
final class OfficeHoursImpactPresenter
{
    /** @param  array{times: list<array>, locked: list<array>, turnedOff: list<array>}  $impact  {@see OfficeHoursSessions::impact()} */
    public function __construct(private readonly array $impact) {}

    /** Nothing booked is affected, so the office hours are saved without a question. */
    public function isEmpty(): bool
    {
        return $this->impact['locked'] === [] && $this->impact['turnedOff'] === [];
    }

    public function title(): string
    {
        return 'Save new office hours?';
    }

    public function text(): string
    {
        $days = $this->lockedDays();

        return $days === 0 ? 'Some booked sessions are no longer offered.'
            : $days.' '.($days === 1 ? 'day already has bookings and keeps its' : 'days already have bookings and keep their').' old times. Booked residents do not move.';
    }

    public function lockedDays(): int
    {
        return count(array_unique(array_map(fn (array $row) => $row['date']->toDateString(), $this->impact['locked'])));
    }

    /** @return list<array{name: string, old: string, new: string}> */
    public function times(): array
    {
        return array_map(fn (array $row) => ['name' => $row['name'], 'old' => $row['old'] ?? 'Not offered', 'new' => $row['new'] ?? 'Not offered'], $this->impact['times']);
    }

    /** @return list<array{date: string, session: string, booked: string}> */
    public function locked(): array
    {
        return array_map($this->row(...), $this->impact['locked']);
    }

    /** @return list<array{date: string, session: string, booked: string}> */
    public function turnedOff(): array
    {
        return array_map($this->row(...), $this->impact['turnedOff']);
    }

    private function row(array $row): array
    {
        return ['date' => $row['date']->format('D, M j, Y'), 'session' => $row['session'].' · '.$row['time'],
            // Cancelled or finished requests also keep a session's times.
            'booked' => $row['booked'] > 0 ? $row['booked'].' booked' : 'Past requests'];
    }
}
