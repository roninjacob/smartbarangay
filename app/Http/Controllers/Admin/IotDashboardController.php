<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\IotDeviceControl;
use App\Services\IotMonitoring;
use Illuminate\Http\Request;

/** IoT dashboard ni admin: status ng ESP32-CAM scanner. */
class IotDashboardController extends Controller
{
    /** Ipinapakita ang dashboard. */
    public function index(IotMonitoring $monitoring)
    {
        return response()->view('admin.iot.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'IoT Dashboard',
            'pageHeading' => 'IoT Dashboard', 'pageSection' => 'Device Monitoring',
            'devices' => config('iot.enabled') ? $monitoring->devices() : [],
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** JSON ng status ng scanner para sa live update. */
    public function data(Request $request, IotMonitoring $monitoring)
    {
        abort_unless(config('iot.enabled'), 503);
        $data = $request->validate(['device' => ['required', 'uuid'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);

        return response()->json($monitoring->report($data['device'], (int) ($data['page'] ?? 1)))
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    /** Hinihiling na i-ON o i-OFF ang scanner. Ang sagot ay tungkol sa request, hindi pa kumpirmasyon ng scanner. */
    public function scanner(Request $request, string $device, IotDeviceControl $control)
    {
        abort_unless(config('iot.enabled'), 503);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $command = $control->setEnabled($device, $request->user(), (bool) $data['enabled']);

        return $this->command($command);
    }

    /** Hinihiling na i-restart ang scanner nang isang beses. Kumpirmado lang kapag nag-boot ulit. */
    public function restart(Request $request, string $device, IotDeviceControl $control)
    {
        abort_unless(config('iot.enabled'), 503);
        $request->validate(['confirm' => ['required', 'accepted']]);

        return $this->command($control->restart($device, $request->user()));
    }

    private function command($command)
    {
        return response()->json(['id' => $command->id, 'revision' => $command->revision, 'type' => $command->type,
            'enabled' => $command->enabled, 'status' => $command->status])
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
