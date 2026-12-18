<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Display data ng Resident Home: greeting, pinakabagong request at progress nito, susunod na appointment at "New
 * request" action. Galing sa reservations na na-load na ng controller; walang query.
 */
final class ResidentHomePresenter
{
    /** Limang step ng normal na flow, ayon sa order (progress bar ng request card). */
    private const FLOW = [
        ReservationStatus::Pending, ReservationStatus::UnderReview, ReservationStatus::Approved,
        ReservationStatus::ReadyForPickup, ReservationStatus::Completed,
    ];

    /** @param  Collection<int, Reservation>  $recent  newest first */
    public function __construct(
        private readonly User $viewer,
        private readonly CarbonInterface $now,
        private readonly Collection $recent,
    ) {}

    public function firstName(): string
    {
        return filled($this->viewer->first_name) ? $this->viewer->first_name : Str::before(trim($this->viewer->name).' ', ' ');
    }

    /** "Magandang umaga, Juan!" (Filipino greeting). */
    public function greeting(): string
    {
        $hour = $this->now->hour;
        $part = $hour < 12 ? 'Magandang umaga' : ($hour < 18 ? 'Magandang hapon' : 'Magandang gabi');

        return $part.', '.$this->firstName().'!';
    }

    /** English na linya sa ilalim ng greeting. */
    public function subline(): string
    {
        $hour = $this->now->hour;
        $part = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        return $part.'. '.($this->latest() ? 'Here is your request.' : 'Request barangay documents and follow each request here.');
    }

    public function date(): CarbonInterface
    {
        return $this->now;
    }

    public function latest(): ?Reservation
    {
        return $this->recent->first();
    }

    /** Ilang step na ang tapos sa normal na flow (1–5), o null para sa Rejected at Cancelled. */
    public function progress(Reservation $reservation): ?int
    {
        $index = array_search($reservation->status, self::FLOW, true);

        return $index === false ? null : $index + 1;
    }

    public function flowLength(): int
    {
        return count(self::FLOW);
    }

    /** Pinakamalapit na appointment ng Approved o Ready for Pickup na request, kung mayroon. */
    public function nextAppointment(): ?Reservation
    {
        $today = $this->now->toDateString();

        return $this->recent
            ->filter(fn (Reservation $reservation) => in_array($reservation->status, [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)
                && $reservation->appointment->date->toDateString() >= $today)
            ->sortBy(fn (Reservation $reservation) => $reservation->appointment->date->toDateString().' '.$reservation->appointment_time_range)
            ->first();
    }

    public function canSubmit(): bool
    {
        return $this->viewer->canSubmitReservations();
    }
}
