<?php

namespace App\Http\Middleware;

use App\Services\ActivityRecorder;
use App\Services\IdleSession;
use App\Support\ActivityEvents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a person out after accounts.idle_minutes without real activity. Every page request and form post is real
 * activity, including search suggestions (they are only sent while someone types). The routes below are timers.
 */
class SignOutWhenIdle
{
    public const MESSAGE = 'You were signed out after %d minutes of inactivity. Sign in again to continue.';

    /** Requests that pages send by themselves; they never keep a session alive. */
    private const BACKGROUND_ROUTES = ['*.notifications.summary', '*.messages.poll', 'verification.status', 'session.activity',
        'admin.iot-dashboard.data', 'admin.iot-scanner.*'];

    public function __construct(private readonly IdleSession $idle, private readonly ActivityRecorder $activity) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->hasSession()) {
            return $next($request);
        }
        $background = $request->routeIs(...self::BACKGROUND_ROUTES);
        if (! $this->idle->started($request)) {
            $this->idle->touch($request);
        }
        if (($background || $this->idle->expired($request)) && $this->idle->scannerInUse($request)) {
            $this->idle->touch($request);
        }
        if ($this->idle->expired($request)) {
            return $this->signOut($request, $background);
        }
        if (! $background) {
            $this->idle->touch($request);
        }

        return $next($request);
    }

    private function signOut(Request $request, bool $background): Response
    {
        $userId = $request->user()->id;
        // Several open tabs can ask at the same moment; the Activity log gets one entry per session.
        if (Cache::add('idle-sign-out:'.hash('sha256', $request->session()->getId()), true, 300)) {
            $this->activity->security(ActivityEvents::SIGNED_OUT_IDLE, $request, $userId, $userId);
        }
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $background || $request->expectsJson()
            ? response()->json(['ok' => false, 'error' => ActivityEvents::SIGNED_OUT_IDLE, 'message' => self::message()], 401)
            : redirect()->route('login', ['signed_out' => 'idle']);
    }

    public static function message(): string
    {
        return sprintf(self::MESSAGE, max(1, (int) config('accounts.idle_minutes')));
    }
}
