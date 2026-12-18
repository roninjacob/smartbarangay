<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\IotDevice;
use App\Models\IotScannerPairing;
use Illuminate\Http\Request;

/** Kailan huling may ginawa ang tao sa browser session na ito, at kailan ito mauubos. */
class IdleSession
{
    private const KEY = 'last_real_activity';

    /** Ganito kadalas lang hinahanap ang active na scanner (bawat segundo nagtatanong ang scanner page). */
    private const SCANNER_CHECK_SECONDS = 60;

    public function __construct(private readonly IotScannerSessions $scanners) {}

    /** Ilang segundo bago ma-sign out kapag walang ginagawa. */
    public function timeout(): int
    {
        return max(1, (int) config('accounts.idle_minutes')) * 60;
    }

    /** Ilang segundo bago mag-sign out lalabas ang warning. */
    public function warning(): int
    {
        return min((int) config('accounts.idle_warning_minutes') * 60, intdiv($this->timeout(), 2));
    }

    /** Sine-save ang oras ng huling activity. */
    public function touch(Request $request): void
    {
        $request->session()->put(self::KEY, now()->getTimestamp());
    }

    /** True kapag may naka-save nang activity time ang session. */
    public function started(Request $request): bool
    {
        return is_int($request->session()->get(self::KEY));
    }

    /** Ilang segundo nang walang ginagawa. */
    public function idleSeconds(Request $request): int
    {
        return max(0, now()->getTimestamp() - (int) $request->session()->get(self::KEY));
    }

    /** Ilang segundo pa bago ma-sign out. */
    public function secondsLeft(Request $request): int
    {
        return max(0, $this->timeout() - $this->idleSeconds($request));
    }

    /** True kapag lampas na sa idle time. */
    public function expired(Request $request): bool
    {
        return $this->secondsLeft($request) === 0;
    }

    /** Nasa counter si admin habang gamit ang IoT scanner, hindi sa browser; activity ang live lease niya. */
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
