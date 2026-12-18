<?php

namespace App\View\Presenters;

use App\Enums\PickupResponse;
use App\Models\Reservation;

/** Pickup plan ng resident sa isang badge at hanggang isang pangungusap, para sa office. */
final class PickupPlanSummary
{
    /** @return array{label: string, tone: string, icon: string, note: ?string} */
    public static function for(Reservation $reservation): array
    {
        [$label, $tone, $icon, $note] = match (true) {
            $reservation->pickup_response === PickupResponse::DayClosed => ['Choosing another day', 'warn', 'clock',
                'The day the resident chose, '.$reservation->expected_date->format('F j, Y').', is closed.'],
            $reservation->hasOtherPickupDay() => ['Another day', 'info', 'calendar', 'Will pick up on '.$reservation->expected_date->format('F j, Y')
                .' (changed from '.$reservation->appointment->date->format('F j, Y').').'],
            $reservation->pickup_response === PickupResponse::Confirmed => ['Confirmed', 'ok', 'check', null],
            $reservation->pickup_response === PickupResponse::CannotAttend => ['Can\'t make it', 'warn', 'alert', 'The resident has not chosen another day yet.'],
            $reservation->isRecentBooking() => ['Confirmed — recent booking', 'ok', 'check', null],
            default => ['Not confirmed', 'neutral', 'clock', null],
        };

        return compact('label', 'tone', 'icon', 'note');
    }
}
