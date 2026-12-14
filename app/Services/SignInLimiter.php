<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;

/** Failed sign-ins per IP address for any email, on top of the existing limit per email and IP address. */
class SignInLimiter
{
    /** Seconds until this address may try again, or null when it is not blocked. */
    public function blockedFor(?string $ip): ?int
    {
        return RateLimiter::tooManyAttempts($this->key($ip), (int) config('accounts.login_ip_max_failures'))
            ? max(1, RateLimiter::availableIn($this->key($ip))) : null;
    }

    /** A successful sign-in does not reset the count: one known account must not buy more guesses for others. */
    public function failed(?string $ip): void
    {
        RateLimiter::hit($this->key($ip), $this->window());
    }

    /** True once per block, so a flood of blocked attempts adds one Activity log entry and not thousands. */
    public function firstBlock(?string $ip, int $seconds): bool
    {
        return RateLimiter::hit($this->key($ip).':blocked', $seconds) === 1;
    }

    private function window(): int
    {
        return (int) config('accounts.login_ip_window_minutes') * 60;
    }

    private function key(?string $ip): string
    {
        return 'login-ip:'.$ip;
    }
}
