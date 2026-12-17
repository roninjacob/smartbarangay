<?php

namespace App\View\Presenters;

use App\Models\Reservation;
use App\Services\ClosedDayBookings;
use Illuminate\Support\Collection;

/** The words of the confirm dialog before a day with bookings is closed, from ClosedDayBookings::plan(). It runs no queries. */
final class ClosedDayImpactPresenter
{
    /** @param  array{cancel: Collection, keep: Collection}  $plan  {@see ClosedDayBookings::plan()} */
    public function __construct(private readonly string $days, private readonly array $plan) {}

    /** Nobody is booked, so the simple confirmation is enough. */
    public function isEmpty(): bool
    {
        return $this->plan['cancel']->isEmpty() && $this->plan['keep']->isEmpty();
    }

    public function title(): string
    {
        return 'Close '.$this->days.'?';
    }

    public function text(): string
    {
        $count = $this->plan['cancel']->count();

        return $count === 0 ? 'No booking will be cancelled. Residents cannot book while it is closed.'
            : $count.' '.($count === 1 ? 'booking will be cancelled. The resident gets' : 'bookings will be cancelled. Each resident gets')
                .' your reason in a pop-up and by email, and can book again.';
    }

    public function action(): string
    {
        $count = $this->plan['cancel']->count();

        return $count === 0 ? 'Close' : 'Close and cancel '.$count;
    }

    /** @return list<array{name: string, initials: string, detail: string}> */
    public function cancelled(): array
    {
        return $this->plan['cancel']->map(fn (Reservation $reservation) => $this->row($reservation))->values()->all();
    }

    /** @return list<array{name: string, initials: string, detail: string, why: string}> */
    public function kept(): array
    {
        return $this->plan['keep']->map(fn (array $row) => [...$this->row($row['reservation']), 'why' => $row['why']])->values()->all();
    }

    private function row(Reservation $reservation): array
    {
        $slot = $reservation->schedule;

        return ['name' => $reservation->submitted_name, 'initials' => $reservation->user->initials(), 'detail' => $reservation->service->name.' · '.$slot->date->format('D, M j').' · '.($slot->sessionName() ?? $slot->timeRange())];
    }
}
