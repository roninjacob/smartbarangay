<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\Schedule;
use App\Support\ServiceFee;

/**
 * Plain-language text shared by the Resident request pages (wizard, My Requests, request details, QR tickets).
 * Display only: it never decides what a resident may do; the controllers and services still do.
 */
final class ResidentRequestCopy
{
    /** Ready for Pickup only after the appointment had ended: not a missed visit, so no warning about one. */
    public const READY_AFTER_APPOINTMENT = 'Your request is ready. Visit the Barangay Calayo hall during office hours with your QR ticket to pay any fee and get your certificate. The certificate is printed when you arrive.';

    /** The normal flow, in order (the timeline and the progress bars). */
    public const FLOW = [
        ReservationStatus::Pending, ReservationStatus::UnderReview, ReservationStatus::Approved,
        ReservationStatus::ReadyForPickup, ReservationStatus::Completed,
    ];

    /** One short line: what happens next for a request in this status. */
    public static function nextStep(ReservationStatus $status): string
    {
        return match ($status) {
            ReservationStatus::Pending => 'Waiting for the office to review it. You can still cancel it.',
            ReservationStatus::UnderReview => 'The office is checking your request and files.',
            ReservationStatus::Approved => 'Approved. Wait for “Ready for Pickup” before you go to the hall.',
            ReservationStatus::ReadyForPickup => 'Ready! Bring your QR ticket and a valid ID to the barangay hall.',
            ReservationStatus::Completed => 'Done. Your document was released.',
            ReservationStatus::Rejected => 'Not approved. Open the request to read the office’s message.',
            ReservationStatus::Cancelled => 'Cancelled. You can start a new request anytime.',
        };
    }

    /** "Morning · 8:00 AM – 12:00 PM", or just the times for a slot outside the office-hours sessions. */
    public static function session(Schedule $appointment): string
    {
        $session = $appointment->sessionName();

        return ($session ? $session.' · ' : '').$appointment->timeRange();
    }

    /** "Free" for a zero fee, otherwise the peso amount ("₱50.00"); the fallback when no fee is known. */
    public static function fee(?string $amount, string $unknown = 'Not recorded'): string
    {
        return $amount !== null && (float) $amount === 0.0 ? 'Free' : ServiceFee::format($amount, $unknown);
    }

    /** Steps done in the normal flow (1–5), or null for Rejected and Cancelled. */
    public static function progress(ReservationStatus $status): ?int
    {
        $index = array_search($status, self::FLOW, true);

        return $index === false ? null : $index + 1;
    }
}
