<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Bilang ng bigong sign-in bawat IP address para sa kahit anong email, dagdag sa existing na limit bawat email at IP.
 */
class SignInLimiter
{
    /** Ilang segundo bago makasubok ulit ang address, o null kapag hindi naka-block. */
    public function blockedFor(?string $ip): ?int
    {
        return RateLimiter::tooManyAttempts($this->key($ip), (int) config('accounts.login_ip_max_failures'))
            ? max(1, RateLimiter::availableIn($this->key($ip))) : null;
    }

    /**
     * Hindi nire-reset ng matagumpay na sign-in ang bilang: hindi dapat makakuha ng dagdag na subok para sa iba ang
     * isang kilalang account.
     */
    public function failed(?string $ip): void
    {
        RateLimiter::hit($this->key($ip), $this->window());
    }

    /** True isang beses bawat block, para isang Activity log entry lang ang sunod-sunod na naka-block na subok. */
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
