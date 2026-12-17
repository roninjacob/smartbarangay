<?php

namespace App\Services;

use App\Enums\ResidencyStatus;
use App\Models\Reservation;
use App\Support\PrintDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Who the office should print for on one day. A suggestion only: the main list is for residents who will surely come, the
 * rest is printed when they arrive, and the admin may print any request that is not locked.
 */
class PrintQueue
{
    public function __construct(private readonly GeneratedReservationDocuments $certificates) {}

    public function day(CarbonInterface $day): PrintDay
    {
        return new PrintDay(CarbonImmutable::parse($day->toDateString(), 'Asia/Manila'),
            Reservation::forPrintDay($day)->get()->map(fn (Reservation $reservation) => $this->row($reservation)));
    }

    /** How many certificates wait to be printed for the day. */
    public function waiting(CarbonInterface $day): int
    {
        return $this->day($day)->main()->count();
    }

    /** @return array{reservation: Reservation, group: string, block: ?string, why: ?string} */
    private function row(Reservation $reservation): array
    {
        $block = $this->certificates->finalizeBlock($reservation);
        if ($reservation->document?->printed_at !== null) {
            return $this->entry($reservation, PrintDay::PRINTED, $block);
        }
        $why = $this->waitsBecause($reservation, $block);

        return $this->entry($reservation, $why === null ? PrintDay::MAIN : PrintDay::OTHERS, $block, $why);
    }

    /** Why this one is better printed when the resident arrives, or null for the main list. */
    private function waitsBecause(Reservation $reservation, ?string $block): ?string
    {
        return match (true) {
            ! $this->certificates->hasSavedLayout($reservation) => 'Certificate is prepared by hand',
            $block === GeneratedReservationDocuments::PAY_FIRST => 'Pay first',
            $block === GeneratedReservationDocuments::PRINTS_PAYMENT => 'Prints payment details',
            $this->certificates->paymentLock($reservation) !== null => 'Payment needs checking',
            (bool) $reservation->asked_to_cancel => 'Asked to cancel',
            ! $reservation->user->is_active || $reservation->user->residency_status === ResidencyStatus::Rejected => 'Check the resident account',
            $reservation->arrival !== null, $reservation->isPickupConfirmed() => null,
            $reservation->pickup_response !== null => 'Can\'t make it',
            default => 'Not confirmed',
        };
    }

    private function entry(Reservation $reservation, string $group, ?string $block, ?string $why = null): array
    {
        return compact('reservation', 'group', 'block', 'why');
    }
}
