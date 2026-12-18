<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\ActivityRecorder;
use App\Support\ActivityEvents;
use App\Support\Mask;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;

/**
 * Sine-save sa Activity log ang sign-in at password events galing sa auth events ng Laravel. Masked na email lang ang
 * naiiwan sa bigong sign-in; hindi kailanman binabasa ang tinype na password.
 */
class RecordSecurityActivity
{
    public function __construct(private readonly ActivityRecorder $recorder) {}

    /** Sine-save ang matagumpay na sign-in. */
    public function handleLogin(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User) {
            return;
        }
        // Pumapasa sa password check ang naka-deactivate na account pero sina-sign out agad ng controller.
        if (! $user->is_active) {
            $this->recorder->security(ActivityEvents::LOGIN_FAILED, request(), null, $user->id,
                ['identifier' => Mask::email($user->email), 'reason' => 'Account is deactivated']);

            return;
        }
        $this->recorder->security(ActivityEvents::LOGIN_SUCCEEDED, request(), $user->id, $user->id,
            $event->remember ? ['remembered' => true] : []);
    }

    /** Sine-save ang sign-out. */
    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User && $event->user->is_active) {
            $this->recorder->security(ActivityEvents::LOGOUT, request(), $event->user->id, $event->user->id);
        }
    }

    /** Sine-save ang maling password, masked ang email. */
    public function handleFailed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;
        $this->recorder->security(ActivityEvents::LOGIN_FAILED, request(), null, $event->user?->getAuthIdentifier(), [
            'identifier' => Mask::email(is_string($email) ? $email : ''),
            'reason' => $event->user ? 'Wrong password' : 'No account uses this email',
        ]);
    }

    /** Sine-save kapag na-block dahil sa sobrang daming subok. */
    public function handleLockout(Lockout $event): void
    {
        $email = $event->request->input('email');
        $this->recorder->security(ActivityEvents::LOGIN_THROTTLED, $event->request, null, User::idForEmail($email),
            ['identifier' => Mask::email(is_string($email) ? $email : '')]);
    }

    /** Sine-save kapag na-reset ang password. */
    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->recorder->security(ActivityEvents::PASSWORD_RESET_COMPLETED, request(), $event->user->getAuthIdentifier(), $event->user->getAuthIdentifier());
    }

    /** Sine-save kapag na-verify ang email. */
    public function handleVerified(Verified $event): void
    {
        $this->recorder->security(ActivityEvents::EMAIL_VERIFIED, request(), $event->user->getAuthIdentifier(), $event->user->getAuthIdentifier());
    }
}
