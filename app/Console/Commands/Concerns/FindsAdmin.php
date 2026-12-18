<?php

namespace App\Console\Commands\Concerns;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Shared na checks ng admin rescue commands: totoong console, may taong nagta-type, at may existing na admin account.
 */
trait FindsAdmin
{
    private function consoleReady(): bool
    {
        if (app()->runningInConsole() && $this->input->isInteractive()) {
            return true;
        }
        $this->error('Run this command yourself in a terminal (SSH). It cannot run from the website or without prompts.');

        return false;
    }

    private function findAdmin(): ?User
    {
        $user = User::find(User::idForEmail($this->argument('email')));
        if ($user?->role === UserRole::Admin) {
            return $user;
        }
        $this->error($user ? 'This email belongs to a resident. This command is for admin accounts only.'
            : 'No account uses this email. Check the spelling.');

        return null;
    }
}
