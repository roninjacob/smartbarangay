<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\QrTicket;
use App\Services\CheckInReservations;
use App\Services\QrTicketVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** QR verification page ni admin (camera ng browser o scanner). */
class QrVerificationController extends Controller
{
    /** Ipinapakita ang verification page. */
    public function index(): Response
    {
        return response()->view('admin.qr-verification.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'QR Verification',
            'pageHeading' => 'QR Verification', 'pageSection' => 'QR Verification',
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** Chine-check ang na-scan na QR at ibinabalik ang request na tugma. */
    public function verify(Request $request, QrTicketVerifier $verifier): JsonResponse
    {
        // Kapag mali ang input, ligtas na sagot ang ibinabalik at hindi inuulit ang laman ng QR.
        try {
            $request->session()->forget(CheckInReservations::SESSION_KEY);
            $result = $verifier->verify($request->input('payload'), function (QrTicket $ticket) use ($request) {
                $request->session()->put(CheckInReservations::SESSION_KEY, app(CheckInReservations::class)->evidence($ticket, $request->user()));
            });
        } catch (QueryException $exception) {
            // Huwag ipakita ang database errors o i-log ang bindings na may laman ng QR.
            return response()->json(['message' => 'Verification is unavailable. Please try again.'], 503)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->json($result)
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
