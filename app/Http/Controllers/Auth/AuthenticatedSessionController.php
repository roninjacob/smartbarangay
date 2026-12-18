<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\SignOutWhenIdle;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\SignInLimiter;
use App\View\Composers\AttentionComposer;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Login at logout. */
class AuthenticatedSessionController extends Controller
{
    /** Ipinapakita ang login page. */
    public function create(Request $request): View
    {
        return view('auth.login', ['notice' => $request->query('signed_out') === 'idle' ? SignOutWhenIdle::message() : null]);
    }

    /** Chine-check ang email at password (may throttle) at sina-sign in ang user. */
    public function store(LoginRequest $request, SignInLimiter $limiter): RedirectResponse|Response|JsonResponse
    {
        if (($seconds = $limiter->blockedFor($request->ip())) !== null) {
            return $this->tooManyFromAddress($request, $limiter, $seconds);
        }
        $credentials = $request->validated();
        $key = 'login:'.Str::transliterate($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout($request));
            throw ValidationException::withMessages([
                'email' => 'Too many sign-in attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($key, 60);
            $limiter->failed($request->ip());
            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        if (! $request->user()->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            RateLimiter::hit($key, 60);
            $limiter->failed($request->ip());
            throw ValidationException::withMessages(['email' => EnsureAccountIsActive::MESSAGE]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        if ($request->user()->role === UserRole::Admin) {
            $request->session()->put(AttentionComposer::POPUP_SESSION_KEY, true);
        }
        $intended = $request->session()->pull('url.intended');
        $verificationUrl = route('verification.verify', [
            'id' => $request->user()->id,
            'hash' => sha1($request->user()->getEmailForVerification()),
        ]);

        // Itutuloy lang ang verification link ng account na ito. Ang signed middleware ang nagche-check ng signature at
        // expiry; hindi pinapansin ang ibang intended URL.
        if (is_string($intended) && Str::before($intended, '?') === $verificationUrl) {
            return redirect()->to($intended);
        }

        return redirect()->route($request->user()->entryRouteName());
    }

    private function tooManyFromAddress(Request $request, SignInLimiter $limiter, int $seconds): Response|JsonResponse
    {
        if ($limiter->firstBlock($request->ip(), $seconds)) {
            event(new Lockout($request));
        }
        $minutes = (int) ceil($seconds / 60);
        $message = 'Too many failed sign-ins from this internet connection. Try again in '.$minutes.' '.Str::plural('minute', $minutes).'.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 429, ['Retry-After' => $seconds])
            : response()->view('auth.login', ['notice' => $message], 429, ['Retry-After' => $seconds]);
    }

    /** Sina-sign out ang user. */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }
}
