<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\QrTicket;

/**
 * QR tickets ng Resident: ticket cards ng listahan at state ng isang ticket page (ready, issued, historical o
 * unavailable). Gamit ang tickets na na-load ng controller; walang query.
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
     * Ano ang sinasabi ng ticket page sa taas ng code. Sumusunod ang "showCode" sa existing rule
     * (ReservationStatus::canDisplayQrTicket); ang "active" ay ticket na maipapakita para kumuha.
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

    /** Ilang step na ang tapos sa normal na flow, o null kapag umalis na. */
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
