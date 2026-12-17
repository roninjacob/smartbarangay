<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\QrTicket;

/**
 * QR tickets for the Resident (06D): the ticket cards of the list and the state of one ticket page
 * (ready, issued, historical or unavailable). Uses the tickets the controller loaded; no queries.
 */
final class ResidentTicketPresenter
{
    public function card(QrTicket $ticket): array
    {
        $reservation = $ticket->reservation;

        return [
            'id' => $ticket->id,
            'request' => $reservation->id,
            'service' => $reservation->service->name,
            'status' => $reservation->status,
            'historical' => $reservation->status === ReservationStatus::Completed,
            'date' => $reservation->appointment->date,
            'session' => ResidentRequestCopy::session($reservation->appointment),
            'issued' => $ticket->generated_at,
            'url' => route('resident.qr-tickets.show', $ticket),
        ];
    }

    /**
     * What the ticket page says above the code. "showCode" follows the existing rule
     * (ReservationStatus::canDisplayQrTicket); "active" is a ticket that can be presented for pickup.
     *
     * @return array{tone: string, icon: string, title: string, text: string, showCode: bool, active: bool}
     */
    public function state(QrTicket $ticket): array
    {
        $status = $ticket->reservation->status;
        if ($status === ReservationStatus::Completed) {
            return ['tone' => 'is-muted', 'icon' => 'history', 'title' => 'Historical ticket — request completed',
                'text' => 'This ticket is retained for your records. It is not an active pickup ticket.', 'showCode' => true, 'active' => false];
        }
        if ($status->canReceiveQrTicket()) {
            $ready = $status === ReservationStatus::ReadyForPickup;

            return ['tone' => $ready ? 'is-ready' : 'is-info', 'icon' => $ready ? 'check-circle' : 'qr',
                'title' => $ready ? 'Your document is ready for pickup' : 'Your QR ticket is available',
                'text' => ResidentRequestCopy::meaning($ticket->reservation), 'showCode' => true, 'active' => true];
        }

        return ['tone' => 'is-problem', 'icon' => 'ban', 'title' => 'QR ticket unavailable',
            'text' => $status->residentMessage().' This ticket cannot be presented for pickup.', 'showCode' => false, 'active' => false];
    }

    /** Steps done in the normal flow, or null when the request left it. */
    public function progress(QrTicket $ticket): ?int
    {
        return ResidentRequestCopy::progress($ticket->reservation->status);
    }

    public function flowLength(): int
    {
        return count(ResidentRequestCopy::FLOW);
    }

    public function session(QrTicket $ticket): string
    {
        return ResidentRequestCopy::session($ticket->reservation->appointment);
    }
}
