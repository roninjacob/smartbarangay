<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Models\QrTicket;
use App\Services\QrTicketRenderer;
use App\View\Presenters\ResidentTicketPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** QR tickets ng resident: listahan, isang ticket at ang QR image. */
class QrTicketController extends Controller
{
    /** Listahan ng QR tickets ng resident. */
    public function index(Request $request): Response
    {
        $tickets = QrTicket::ownedBy($request->user())->with(['reservation.service', 'reservation.schedule'])
            ->newestFirst()->paginate(10);

        return response()->view('resident.qr-tickets.index', [
            ...$this->shellData('QR tickets'), 'tickets' => $tickets, 'presenter' => new ResidentTicketPresenter,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Isang QR ticket (boarding pass). */
    public function show(Request $request, string $qrTicket): Response
    {
        $ticket = QrTicket::ownedBy($request->user())->whereKey($qrTicket)
            ->with(['reservation.service', 'reservation.schedule'])->firstOrFail();

        return response()->view('resident.qr-tickets.show', [
            ...$this->shellData('QR ticket'), 'ticket' => $ticket, 'reservation' => $ticket->reservation,
            'presenter' => new ResidentTicketPresenter,
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** QR image ng ticket, para sa may-ari lang. */
    public function image(Request $request, string $qrTicket, QrTicketRenderer $renderer): Response
    {
        // Chine-check muna ang may-ari at status bago gawin ang QR image.
        $ticket = QrTicket::ownedBy($request->user())->whereKey($qrTicket)->with('reservation')->firstOrFail();
        abort_unless($ticket->reservation->status->canDisplayQrTicket(), 404);

        return response($renderer->render($ticket), 200, [
            'Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function shellData(string $heading): array
    {
        return ['roleLabel' => 'Resident', 'navigation' => config('navigation.resident'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'QR tickets'];
    }
}
