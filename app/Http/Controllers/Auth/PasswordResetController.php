<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordResetLinkRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\ActivityRecorder;
use App\Services\PasswordSessionRevocation;
use App\Support\ActivityEvents;
use App\Support\Mask;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Forgot password at reset password. */
class PasswordResetController extends Controller
{
    public const SENT_MESSAGE = 'If an eligible account exists for that email address, a password reset link has been sent.';

    /** Form para humingi ng reset link. */
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    /** Nagpapadala ng reset link kapag may verified na account. */
    public function send(PasswordResetLinkRequest $request, ActivityRecorder $activity): RedirectResponse
    {
        $email = $request->validated('email');
        $activity->security(ActivityEvents::PASSWORD_RESET_REQUESTED, $request, null, User::idForEmail($email),
            ['identifier' => Mask::email($email)]);
        try {
            Password::sendResetLink($this->verifiedCredentials($request->validated()));
        } catch (TransportExceptionInterface $exception) {
            // Huwag sabihin kung may account ang email, kahit pumalya ang pagpapadala.
            report($exception);
        }

        return redirect()->route('password.request')->with('status', self::SENT_MESSAGE);
    }

    /** Form para sa bagong password. */
    public function reset(Request $request, string $token): View|Response
    {
        $email = $request->query('email', '');
        $email = is_string($email) ? strtolower(trim($email)) : '';
        $user = strlen($email) <= 255 ? User::where('email', $email)->first() : null;
        if (! $user || ! $user->hasVerifiedEmail() || ! Password::tokenExists($user, $token)) {
            return response()->view('auth.reset-invalid', [], 400);
        }

        return view('auth.reset-password', compact('token', 'email'));
    }

    /** Sine-save ang bagong password. */
    public function update(ResetPasswordRequest $request): RedirectResponse
    {
        $wasSignedIn = $request->user() !== null;
        $status = Password::reset($this->verifiedCredentials($request->validated()), function (User $user, string $password) {
            app(PasswordSessionRevocation::class)->reset($user, $password);
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return redirect()->route('password.request')->with('reset_error',
                'This password reset link is invalid or has expired.');
        }

        // The browser may remember a different account from the one that just reset its password.
        if ($wasSignedIn) {
            Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName()));
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status',
            'Your password has been reset successfully. You may now sign in.');
    }

    private function verifiedCredentials(array $credentials): array
    {
        // Sa paghahanap ng user ng broker chine-check ang eligibility, para sa paggawa at paggamit ng link.
        $credentials[] = fn (Builder $query) => $query->whereNotNull('email_verified_at');

        return $credentials;
    }
}
