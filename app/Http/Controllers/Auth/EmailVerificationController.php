<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangeVerificationEmailRequest;
use App\Models\User;
use App\Services\AccountNotifications;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Email verification: notice, link, resend at pagpalit ng email bago ma-verify. */
class EmailVerificationController extends Controller
{
    /** Page na nagsasabing i-verify ang email. */
    public function notice(Request $request): View|RedirectResponse
    {
        return ! $request->user()->fresh()->requiresEmailVerification()
            ? redirect()->route($request->user()->homeRouteName())
            : view('auth.verify-email');
    }

    /** JSON kung verified na (para sa auto-refresh ng page). */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user()->fresh();
        abort_unless($user && $user->is_active, 403);
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return response()->json(['verified' => $user->hasVerifiedEmail(),
            'redirect' => $user->hasVerifiedEmail() ? route($user->homeRouteName(), absolute: false) : null])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Bine-verify ang email galing sa link. */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->is_active && hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash')), 403);
            $request->setUserResolver(fn () => $user);
            $firstVerification = ! $user->hasVerifiedEmail();
            $request->fulfill();
            if ($firstVerification && $user->role === UserRole::Resident) {
                app(AccountNotifications::class)->newResidentWaiting($user);
            }
            Auth::setUser($user);
        });

        return redirect()->route($request->user()->homeRouteName())
            ->with('status', 'Email verified successfully.');
    }

    /** Nagpapadala ulit ng verification email. */
    public function resend(Request $request): RedirectResponse
    {
        if (! $request->user()->fresh()->requiresEmailVerification()) {
            return redirect()->route($request->user()->homeRouteName());
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return redirect()->route('verification.notice')->with('warning',
                'We could not send the verification email. Please try again shortly or contact the Barangay Calayo office.');
        }

        return redirect()->route('verification.notice')->with('status',
            'A new verification link has been sent to your email address.');
    }

    /** Form para palitan ang email bago ma-verify. */
    public function editEmail(Request $request): View|RedirectResponse
    {
        return $request->user()->role === UserRole::Resident && $request->user()->requiresEmailVerification()
            ? view('auth.change-verification-email')
            : redirect()->route($request->user()->entryRouteName());
    }

    /** Sine-save ang bagong email at nagpapadala ng bagong link. */
    public function updateEmail(ChangeVerificationEmailRequest $request): RedirectResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->is_active && $user->role === UserRole::Resident && $user->requiresEmailVerification(), 403);
            abort_unless(Hash::check($request->validated('current_password'), $user->password), 403);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->email = $request->validated('email');
            $user->email_verified_at = null;
            $user->save();

            return $user;
        });
        $request->session()->forget('url.intended');
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        try {
            $user->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return redirect()->route('verification.notice')->with('warning',
                'Your email address was updated, but we could not send the verification email. Please try resending it shortly.');
        }

        return redirect()->route('verification.notice')->with('status',
            'Your email address has been updated. A new verification link has been sent.');
    }
}
