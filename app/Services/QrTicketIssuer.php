<?php

namespace App\Services;

use App\Models\QrTicket;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gumagawa ng QR ticket kapag Approved ang request (isa lang bawat request). */
class QrTicketIssuer
{
    /** Ginagawa ang ticket kung wala pa; null kapag hindi pa puwede. */
    public function issue(Reservation $reservation): ?QrTicket
    {
        // Naka-lock sa reservation row ang lahat ng gumagawa ng ticket, kasama ang approval at backfill. Kasama ang
        // nested transactions sa transaction ng approval at history ni admin.
        return DB::transaction(function () use ($reservation) {
            $locked = Reservation::lockForUpdate()->findOrFail($reservation->id);
            if (! $locked->status->canReceiveQrTicket()) {
                return null;
            }

            $existing = $locked->qrTicket()->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            // Ang UUID v4 ay galing sa secure na random bytes at kasya sa schema ng ticket.
            $credential = (string) Str::uuid();

            return $locked->qrTicket()->create([
                'ticket_code' => $credential,
                'qr_payload' => $credential,
                'generated_at' => now(),
            ]);
        });
    }
}
