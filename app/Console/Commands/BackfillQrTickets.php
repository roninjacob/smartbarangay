<?php

namespace App\Console\Commands;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\QrTicketIssuer;
use Illuminate\Console\Command;

/** Command para gawan ng QR ticket ang mga Approved na request na wala pang ticket. */
class BackfillQrTickets extends Command
{
    protected $signature = 'smartbarangay:backfill-qr-tickets {--dry-run : Count eligible reservations without issuing tickets}';

    protected $description = 'Issue missing QR tickets for existing Approved / Ready for Pickup reservations';

    /** Iniisa-isa ang mga request na kulang ng ticket at ginagawan sila gamit ang QrTicketIssuer. */
    public function handle(QrTicketIssuer $tickets): int
    {
        $eligible = array_filter(ReservationStatus::cases(), fn ($status) => $status->canReceiveQrTicket());
        $query = Reservation::whereIn('status', $eligible)->whereDoesntHave('qrTicket');
        if ($this->option('dry-run')) {
            $this->info('Dry run: '.$query->count().' eligible reservation(s) without a QR ticket. No records changed.');

            return self::SUCCESS;
        }

        $issued = 0;
        $query->chunkById(100, function ($reservations) use ($tickets, &$issued) {
            foreach ($reservations as $reservation) {
                // Chine-check ulit ang status at kung may ticket na habang naka-lock ang row sa issuer.
                $ticket = $tickets->issue($reservation);
                if ($ticket?->wasRecentlyCreated) {
                    $issued++;
                }
            }
        });
        $this->info('Issued '.$issued.' missing QR ticket(s). Existing tickets and reservation history were preserved.');

        return self::SUCCESS;
    }
}
