<?php

namespace App\View\Presenters;

use App\Enums\PickupResponse;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\CarbonImmutable;

/** The "Will you come?" card of the resident's request page. It shows one question or one answer at a time; no queries. */
final readonly class PickupPlanPresenter
{
    /**
     * @param  list<CarbonImmutable>  $days  open days the resident may choose
     * @param  ?string  $suggested  "yes" or "no" when the resident came from a button in an email
     */
    public function __construct(private Reservation $reservation, private bool $canAnswer, private bool $canChooseDay, private array $days = [],
        private ?CarbonImmutable $until = null, private ?string $suggested = null) {}

    /** ask, confirmed, recent, options, moved, choose_again or closed; null when there is nothing to say. */
    public function state(): ?string
    {
        $reservation = $this->reservation;
        if (! in_array($reservation->status, [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true) || $reservation->arrival) {
            return null;
        }

        return match (true) {
            $reservation->pickup_response === PickupResponse::DayClosed => 'choose_again',
            (bool) $reservation->visit_ends_at?->isPast() => null,
            $reservation->hasOtherPickupDay() => 'moved',
            $reservation->pickup_response === PickupResponse::Confirmed => 'confirmed',
            $reservation->pickup_response === PickupResponse::CannotAttend => $this->canAnswer ? 'options' : 'closed',
            $reservation->isRecentBooking() => 'recent',
            $this->canAnswer => 'ask',
            default => null,
        };
    }

    public function tone(): string
    {
        return match ($this->state()) {
            'confirmed', 'recent', 'moved' => 'is-yes',
            'options', 'choose_again', 'closed' => 'is-no',
            default => 'is-ask',
        };
    }

    public function icon(): string
    {
        return match ($this->state()) {
            'confirmed', 'recent' => 'check-circle',
            'moved', 'choose_again' => 'calendar',
            'options', 'closed' => 'clock',
            default => 'bell',
        };
    }

    public function title(): string
    {
        $day = $this->reservation->expected_date->format('l, F j');

        return match ($this->state()) {
            'ask' => 'Will you come on '.$day.'?',
            'confirmed' => 'You said you will come on '.$day.'.',
            'recent' => 'Confirmed — recent booking',
            'options' => 'No problem. What would you like to do?',
            'moved' => 'You will pick it up on '.$day.'.',
            'choose_again' => 'Please choose another pickup day.',
            default => 'You said you can\'t make it.',
        };
    }

    public function text(): string
    {
        return match ($this->state()) {
            'ask' => 'Your answer helps the office print your document in time.',
            'confirmed' => 'Thank you! The office will expect you.',
            'recent' => 'You booked less than 24 hours before your appointment, so we already expect you.',
            'options' => 'Your request is not cancelled.',
            'moved' => 'Changed from '.$this->reservation->appointment->date->format('F j').'. Come during office hours.',
            'choose_again' => 'The barangay office is closed on '.$this->reservation->expected_date->format('F j, Y').'.',
            default => 'It is too late to change this here. Please message the office.',
        };
    }

    public function canChooseDay(): bool
    {
        return $this->canChooseDay;
    }

    /** @return list<array{value: string, label: string}> */
    public function days(): array
    {
        return array_map(fn (CarbonImmutable $day) => ['value' => $day->toDateString(), 'label' => $day->format('l, F j')], $this->days);
    }

    /** The last moment the answer can be changed, while it still can. */
    public function until(): ?string
    {
        return $this->canAnswer ? $this->until?->format('F j, g:i A') : null;
    }

    public function suggests(string $answer): bool
    {
        return $this->suggested === $answer;
    }
}
