<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\IotDevice;
use App\Models\IotScannerPairing;
use Illuminate\Http\Request;

/** When this browser session last did something the person asked for, and when it runs out. */
class IdleSession
{
    private const KEY = 'last_real_activity';

    /** An active scanner is looked up at most this often (the scanner page polls every second). */
    private const SCANNER_CHECK_SECONDS = 60;

    public function __construct(private readonly IotScannerSessions $scanners) {}

    public function timeout(): int
    {
        return max(1, (int) config('accounts.idle_minutes')) * 60;
    }

    public function warning(): int
    {
        return min((int) config('accounts.idle_warning_minutes') * 60, intdiv($this->timeout(), 2));
    }

    public function touch(Request $request): void
    {
        $request->session()->put(self::KEY, now()->getTimestamp());
    }

    public function started(Request $request): bool
    {
        return is_int($request->session()->get(self::KEY));
    }

    public function idleSeconds(Request $request): int
    {
        return max(0, now()->getTimestamp() - (int) $request->session()->get(self::KEY));
    }

    public function secondsLeft(Request $request): int
    {
        return max(0, $this->timeout() - $this->idleSeconds($request));
    }

    public function expired(Request $request): bool
    {
        return $this->secondsLeft($request) === 0;
    }

    /** An admin using the IoT scanner works at the counter, not in the browser; their live lease counts as activity. */
    public function scannerInUse(Request $request): bool
    {
        if (! config('iot.enabled') || $request->user()->role !== UserRole::Admin || $this->idleSeconds($request) < self::SCANNER_CHECK_SECONDS) {
            return false;
        }

        return IotScannerPairing::where('admin_id', $request->user()->id)->get()->contains(function (IotScannerPairing $lease) use ($request): bool {
            $device = IotDevice::find($lease->device_id);

            return $device !== null && $this->scanners->owns($lease, $request) && $this->scanners->live($lease, $device);
        });
    }
}
