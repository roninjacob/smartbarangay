<?php

namespace App\Support;

use App\Models\Reservation;

/** The one sentence that tells a resident when to come for a ready document, on the page, in the app and in emails. */
final class PickupWording
{
    public const READY = 'Your request is ready. Come on your appointment day with your QR ticket and a valid ID.';

    public const READY_LATE = 'Your request is ready. Come during office hours with your QR ticket and a valid ID.';

    public const PAY_FIRST = 'Please pay at the barangay hall first; your document will be printed after payment.';

    public static function ready(Reservation $reservation): string
    {
        return match (true) {
            (bool) $reservation->visit_ends_at?->isPast() => self::READY_LATE,
            $reservation->hasOtherPickupDay() => 'Your request is ready. Come on '.$reservation->expected_date->format('F j, Y').' with your QR ticket and a valid ID.',
            default => self::READY,
        };
    }
}
