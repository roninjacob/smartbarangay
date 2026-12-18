<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\IotAutomaticScanner;
use App\Services\IotScannerSessions;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Koneksyon ng QR verification page ni admin sa scanner (pair, poll, preview). */
class IotScannerController extends Controller
{
    /** Listahan ng scanners na puwedeng ikonekta. */
    public function devices(Request $request, IotScannerSessions $scanners): JsonResponse
    {
        return $this->respond(['devices' => $scanners->devices($request)]);
    }

    /** Gumagawa ng pairing code. */
    public function challenge(Request $request, IotScannerSessions $scanners): JsonResponse
    {
        $id = $request->input('device_id');
        abort_unless(is_string($id) && preg_match('/\A[0-9a-f-]{36}\z/', $id), 422);
        $result = $scanners->challenge($request, $id);
        $writer = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd));
        $result['qr_svg'] = $writer->writeString($result['challenge']);
        unset($result['challenge']);

        return $this->respond($result);
    }

    /** Kinukuha ang bagong scan result para sa page. */
    public function poll(Request $request, IotScannerSessions $scanners): JsonResponse
    {
        // Optional: i-acknowledge o patuloy na i-review ang isang verification event.
        $request->validate(['ack' => ['sometimes', 'nullable', 'uuid'], 'review' => ['sometimes', 'nullable', 'uuid']]);

        return $this->respond($scanners->poll($request));
    }

    /** Dinidiskonekta ang scanner sa page. */
    public function disconnect(Request $request, IotScannerSessions $scanners): JsonResponse
    {
        $scanners->disconnect($request);

        return $this->respond(['state' => 'unpaired']);
    }

    /** Kinokonekta ang page sa automatic scanner. */
    public function connect(Request $request, IotAutomaticScanner $scanner): JsonResponse
    {
        $data = $request->validate(['device_id' => ['required', 'uuid'], 'preview' => ['sometimes', 'boolean']]);

        return $this->respond($scanner->connect($request, $data['device_id'], (bool) ($data['preview'] ?? false)));
    }

    /** Status ng camera preview. */
    public function preview(Request $request, IotAutomaticScanner $scanner): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        return $this->respond($scanner->preview($request, (bool) $data['enabled']));
    }

    /** Pinakabagong camera frame. */
    public function frame(Request $request, IotAutomaticScanner $scanner): Response
    {
        // Optional: sequence na nakikita na ng page. Kapag walang bagong frame, 204 ang sagot.
        $known = $request->header('X-SB-Frame-After');
        $frame = $scanner->frameSnapshot($request, is_string($known) && ctype_digit($known) && strlen($known) <= 10 ? (int) $known : null);

        return response($frame['jpeg'] ?? '', $frame['jpeg'] === null ? 204 : 200)->header('X-SB-Frame-Age-Ms', (string) $frame['age_ms'])
            ->header('X-SB-Frame-Sequence', (string) $frame['sequence'])->header('Content-Type', 'image/jpeg')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function respond(array $body): JsonResponse
    {
        return response()->json($body)->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'no-referrer');
    }
}
