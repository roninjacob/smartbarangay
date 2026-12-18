<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Support\PickupWording;
use App\Support\ServiceFee;

/**
 * Simpleng text na shared ng Resident request pages (wizard, My Requests, request details, QR tickets). Display lang:
 * hindi ito nagdedesisyon kung ano ang puwede; ang controllers at services pa rin.
 */
final class ResidentRequestCopy
{
    /** Normal na flow, ayon sa order (timeline at progress bars). */
    public const FLOW = [
        ReservationStatus::Pending, ReservationStatus::UnderReview, ReservationStatus::Approved,
        ReservationStatus::ReadyForPickup, ReservationStatus::Completed,
    ];

    /** Isang maikling linya: ano ang susunod para sa status na ito. */
    public static function nextStep(ReservationStatus $status): string
    {
        return match ($status) {
            ReservationStatus::Pending => 'Waiting for the office to review it. You can still cancel it.',
            ReservationStatus::UnderReview => 'The office is checking your request and files.',
            ReservationStatus::Approved => 'Your document is being prepared. Wait for “Ready for Pickup” before you go.',
            ReservationStatus::ReadyForPickup => 'Ready! Bring your QR ticket and a valid ID to the barangay hall.',
            ReservationStatus::Completed => 'Done. Your document was released.',
            ReservationStatus::Rejected => 'Not approved. Open the request to read the office’s message.',
            ReservationStatus::Cancelled => 'Cancelled. You can start a new request anytime.',
        };
    }

    /** Parehong linya para sa isang request; ang ibinalik na request ay naghihintay sa resident, hindi sa office. */
    public static function nextStepFor(Reservation $reservation): string
    {
        return match (true) {
            $reservation->needsCorrection() => 'The office needs a correction. Open the request to fix it.',
            $reservation->wasCorrected() => 'You corrected it. Waiting for the office to review it again.',
            default => self::nextStep($reservation->status),
        };
    }

    /** Ano ang ibig sabihin ng status para sa resident. Sa ready na document, sinasabi rin kung kailan pupunta. */
    public static function meaning(Reservation $reservation): string
    {
        if ($reservation->needsCorrection()) {
            return 'The office needs a correction before it can continue. Your schedule is kept.';
        }

        return $reservation->status === ReservationStatus::ReadyForPickup ? PickupWording::ready($reservation) : $reservation->status->residentMessage();
    }

    /** "Morning · 8:00 AM – 12:00 PM", o oras lang para sa slot na wala sa office-hours sessions. */
    public static function session(Schedule $appointment): string
    {
        $session = $appointment->sessionName();

        return ($session ? $session.' · ' : '').$appointment->timeRange();
    }

    /** "Free" kapag zero ang fee, kung hindi ay peso amount ("₱50.00"); fallback kapag walang alam na fee. */
    public static function fee(?string $amount, string $unknown = 'Not recorded'): string
    {
        return $amount !== null && (float) $amount === 0.0 ? 'Free' : ServiceFee::format($amount, $unknown);
    }

    /** Ilang step na ang tapos sa normal na flow (1–5), o null para sa Rejected at Cancelled. */
    public static function progress(ReservationStatus $status): ?int
    {
        $index = array_search($status, self::FLOW, true);

        return $index === false ? null : $index + 1;
    }
}
