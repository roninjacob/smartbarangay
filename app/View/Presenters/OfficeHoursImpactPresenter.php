<?php

namespace App\View\Presenters;

use App\Models\OfficeHour;
use App\Services\OfficeHoursSessions;

/** Mga salita ng confirm dialog ng office hours, galing sa OfficeHoursSessions::impact(). Walang query. */
final class OfficeHoursImpactPresenter
{
    /** @param  array{times: list<array>, locked: list<array>}  $impact  {@see OfficeHoursSessions::impact()} */
    public function __construct(private readonly array $impact) {}

    /** Walang naapektuhang booking, kaya sine-save agad ang office hours nang walang tanong. */
    public function isEmpty(): bool
    {
        return $this->impact['locked'] === [];
    }

    public function title(): string
    {
        return 'Save new office hours?';
    }

    public function text(): string
    {
        $days = $this->lockedDays();

        return $days.' '.($days === 1 ? 'day already has bookings and keeps its' : 'days already have bookings and keep their').' booked sessions. Residents do not move and nothing is turned off.';
    }

    public function note(): string
    {
        return 'These sessions show “'.OfficeHour::SPECIAL_HOURS_LABEL.'” and can still be booked. All other days will use the new office hours.';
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

    private function row(array $row): array
    {
        return ['date' => $row['date']->format('D, M j, Y'), 'session' => $row['session'].' · '.$row['time'],
            // Naiiwan din ang oras ng session kapag may cancelled o tapos na requests.
            'booked' => $row['booked'] > 0 ? $row['booked'].' booked' : 'Past requests'];
    }
}
