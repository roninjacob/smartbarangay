<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\CheckinLog;
use App\Models\QrTicket;
use App\Models\Reservation;
use Illuminate\Support\Facades\Storage;

/** Dito vine-verify ang QR ticket: hinahanap ang request at sinasabi kung puwedeng mag-check in o mag-release. */
class QrTicketVerifier
{
    // Mga resulta ng transaction. Hindi ito ginagawa ng verification; hiwalay na action ni admin ang check-in.
    public const CHECK_IN_AUTHORIZED = 'check_in_authorized';

    public const CHECKED_IN = 'checked_in';

    public const NOT_READY = 'not_ready';

    public const DENIED = 'denied';

    /** Chine-check ang QR payload at ibinabalik ang resulta at details ng request. */
    public function verify(mixed $payload, ?\Closure $onVerified = null): array
    {
        $invalid = ['valid' => false, 'outcome' => self::DENIED, 'reason' => 'unknown', 'message' => 'Unknown or invalid QR ticket.'];
        if (! is_string($payload) || strlen($payload) !== 41 || ! preg_match('/\ASBQ1:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $payload)) {
            return $invalid;
        }

        // Ang laman ng QR ang naghahanap ng sariling reservation. Huwag tanggapin ang owner o reservation ID galing sa
        // client.
        $ticket = QrTicket::with(['reservation.user', 'reservation.service', 'reservation.schedule'])
            ->where('qr_payload', substr($payload, 5))->first();
        $reservation = $ticket?->reservation;
        if (! $reservation || ! hash_equals($ticket->ticket_code, $ticket->qr_payload)
            || ! $reservation->user || ! $reservation->service || ! $reservation->schedule
            || $reservation->user->role !== UserRole::Resident) {
            return $invalid;
        }
        // Hindi na magagamit ang lumang Completed na ticket kahit walang naka-save na usage.
        if ($ticket->isUsed() || $reservation->status === ReservationStatus::Completed) {
            return ['valid' => false, 'outcome' => self::DENIED, 'reason' => 'completed',
                'message' => 'This QR ticket has already completed its transaction.'];
        }
        if (! $reservation->status->canReceiveQrTicket()) {
            return ['valid' => false, 'outcome' => self::DENIED, 'reason' => 'not_eligible',
                'message' => 'This reservation is not eligible for QR verification.'];
        }
        // Para lang sa window ni admin ang reason; "denied" pa rin ang matatanggap ng scanner.
        if (! $reservation->user->is_active) {
            return ['valid' => false, 'outcome' => self::DENIED, 'reason' => 'account_deactivated',
                'message' => 'Account deactivated — confirm with the office.'];
        }
        if (! $reservation->user->hasVerifiedEmail()) {
            return ['valid' => false, 'outcome' => self::DENIED, 'reason' => 'account_unverified',
                'message' => 'Account email is not verified — confirm with the office.'];
        }

        $onVerified?->__invoke($ticket);

        // Sinasabi kung anong transaction ang pinapayagan ng ticket ngayon; walang binabago dito.
        $arrival = $reservation->checkinLogs()->where('verification_result', CheckinLog::ARRIVAL)->first();
        $outcome = $reservation->status !== ReservationStatus::ReadyForPickup ? self::NOT_READY
            : ($arrival ? self::CHECKED_IN : self::CHECK_IN_AUTHORIZED);

        return ['valid' => true, 'outcome' => $outcome, 'message' => 'Valid QR Ticket',
            'reservation_url' => route('admin.reservations.show', $reservation),
            'check_in_url' => $outcome === self::CHECK_IN_AUTHORIZED ? route('admin.reservations.check-in.store', $reservation) : null,
            'reservation' => [
                'reference' => '#'.$reservation->id,
                'resident' => $reservation->submitted_name,
                'service' => $reservation->service->name,
                'schedule' => $reservation->appointment->date->format('F j, Y').' · '.
                    substr($reservation->appointment->start_time, 0, 5).'–'.substr($reservation->appointment->end_time, 0, 5),
                'status' => $reservation->status->label(),
                'checked_in_at' => $arrival?->verified_at?->timezone('Asia/Manila')->format('F j, Y, g:i A'),
                ...$this->identity($reservation),
            ]];
    }

    /**
     * Dagdag na tulong sa window ni admin kapag mayroon: photo (admin-only route), nagbagong pangalan at na-reject na
     * residency. Hindi ito natatanggap ng scanner at hindi nagbabago ang resulta.
     */
    private function identity(Reservation $reservation): array
    {
        $path = $reservation->user->ownedProfilePicturePath();

        return array_filter([
            'photo_url' => $path !== null && Storage::disk('local')->exists($path) ? route('admin.users.picture', $reservation->user) : null,
            'resident_now' => $reservation->renamed_to,
            'residency_warning' => $reservation->user->residency_status === ResidencyStatus::Rejected
                ? 'Residency rejected on '.($reservation->user->residency_reviewed_at?->timezone('Asia/Manila')->format('F j, Y') ?? 'an earlier date').'. Review this request before releasing the document.' : null,
        ]);
    }
}
