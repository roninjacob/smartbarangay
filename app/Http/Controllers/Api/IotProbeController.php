<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** IoT API: simpleng check kung naaabot ng device ang server. */
class IotProbeController extends Controller
{
    /** Sumasagot ng OK para sa authenticated na device. */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'api_version' => '1',
            'request_id' => (string) Str::uuid(),
            'server_time' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
        ]);
    }
}
