<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\GeneratedReservationDocuments;

/**
 * Iisang pangungusap na nagsasabi sa resident kung kailan kukunin ang ready na document, sa page, sa app at sa email.
 */
final class PickupWording
{
    public const READY = 'Your request is ready. Come on your appointment day with your QR ticket and a valid ID.';

    public const READY_LATE = 'Your request is ready. Come during office hours with your QR ticket and a valid ID.';

    public const PAY_FIRST = 'Please pay at the barangay hall first; your document will be printed after payment.';

    /** Pagkatapos i-reopen ng office ang request; walang period para masundan ng request number. */
    public static function reopened(Reservation $reservation): string
    {
        if ($reservation->status === ReservationStatus::ReadyForPickup && ! $reservation->document
            && app(GeneratedReservationDocuments::class)->hasSavedLayout($reservation)) {
            $when = $reservation->hasOtherPickupDay() && $reservation->visit_ends_at?->isFuture()
                ? 'on '.$reservation->expected_date->format('F j, Y') : 'during office hours';
            $next = self::payBeforePrinting($reservation) ? self::PAY_FIRST : 'The office will prepare a new copy.';

            return 'Your request was reopened. '.$next.' Come '.$when.' with your QR ticket and a valid ID';
        }

        return match (true) {
            $reservation->status !== ReservationStatus::ReadyForPickup => 'Your request was reopened. The office will continue it and your appointment stays the same',
            $reservation->hasOtherPickupDay() && $reservation->visit_ends_at->isFuture() => 'Your request was reopened. You can pick it up. Come on '.$reservation->expected_date->format('F j, Y').' with your QR ticket and a valid ID',
            default => 'Your request was reopened. You can pick it up. Come during office hours with your QR ticket and a valid ID',
        };
    }

    /** Pangungusap para sa Ready for Pickup na request. */
    public static function ready(Reservation $reservation): string
    {
        if (self::payBeforePrinting($reservation)) {
            $when = $reservation->visit_ends_at?->isPast() ? 'during office hours' : 'on your appointment day';

            return 'Your request is ready for payment. Come '.$when.' with your QR ticket and a valid ID. '.self::PAY_FIRST;
        }

        return match (true) {
            (bool) $reservation->visit_ends_at?->isPast() => self::READY_LATE,
            $reservation->hasOtherPickupDay() => 'Your request is ready. Come on '.$reservation->expected_date->format('F j, Y').' with your QR ticket and a valid ID.',
            default => self::READY,
        };
    }

    public static function payBeforePrinting(Reservation $reservation): bool
    {
        $documents = app(GeneratedReservationDocuments::class);

        return $documents->hasSavedLayout($reservation) && ! $reservation->document
            && in_array($documents->paymentLock($reservation),
                [GeneratedReservationDocuments::PAY_FIRST, GeneratedReservationDocuments::PRINTS_PAYMENT], true);
    }
}
