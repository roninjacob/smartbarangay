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
 * Sign-in and password events for the Activity log, from Laravel's own auth events (found by event discovery).
 * Only a masked email is kept for a failed or blocked sign-in; the typed password is never read.
 */
class RecordSecurityActivity
{
    public function __construct(private readonly ActivityRecorder $recorder) {}

    public function handleLogin(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User) {
            return;
        }
        // A deactivated account passes the password check but is signed straight back out by the controller.
        if (! $user->is_active) {
            $this->recorder->security(ActivityEvents::LOGIN_FAILED, request(), null, $user->id,
                ['identifier' => Mask::email($user->email), 'reason' => 'Account is deactivated']);

            return;
        }
        $this->recorder->security(ActivityEvents::LOGIN_SUCCEEDED, request(), $user->id, $user->id,
            $event->remember ? ['remembered' => true] : []);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User && $event->user->is_active) {
            $this->recorder->security(ActivityEvents::LOGOUT, request(), $event->user->id, $event->user->id);
        }
    }

    public function handleFailed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;
        $this->recorder->security(ActivityEvents::LOGIN_FAILED, request(), null, $event->user?->getAuthIdentifier(), [
            'identifier' => Mask::email(is_string($email) ? $email : ''),
            'reason' => $event->user ? 'Wrong password' : 'No account uses this email',
        ]);
    }

    public function handleLockout(Lockout $event): void
    {
        $email = $event->request->input('email');
        $this->recorder->security(ActivityEvents::LOGIN_THROTTLED, $event->request, null, User::idForEmail($email),
            ['identifier' => Mask::email(is_string($email) ? $email : '')]);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->recorder->security(ActivityEvents::PASSWORD_RESET_COMPLETED, request(), $event->user->getAuthIdentifier(), $event->user->getAuthIdentifier());
    }

    public function handleVerified(Verified $event): void
    {
        $this->recorder->security(ActivityEvents::EMAIL_VERIFIED, request(), $event->user->getAuthIdentifier(), $event->user->getAuthIdentifier());
    }
}
