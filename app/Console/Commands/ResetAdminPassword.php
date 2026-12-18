<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsAdmin;
use App\Services\AdminAccountAccess;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Console\Exception\RuntimeException;

/** SSH command para palitan ang password ng naka-lock na admin. */
class ResetAdminPassword extends Command
{
    use FindsAdmin;

    protected $signature = 'smartbarangay:admin-password {email : Email address of the admin}';

    protected $description = 'Set a new password for a locked-out admin (the password is typed, never an argument)';

    /** Hinihingi ang bagong password nang dalawang beses, sine-save, at sina-sign out ang admin sa lahat ng device. */
    public function handle(AdminAccountAccess $access): int
    {
        if (! $this->consoleReady() || ! ($admin = $this->findAdmin())) {
            return self::FAILURE;
        }
        if (! $admin->is_active || ! $admin->hasVerifiedEmail()) {
            $this->error($admin->is_active ? 'This admin has not verified their email. They must open the verification link first.'
                : 'This admin is deactivated. Run smartbarangay:admin-status with --activate first.');

            return self::FAILURE;
        }

        $this->info('New password for '.$admin->name.' ('.$admin->email.'). Nothing is shown while you type.');
        try {
            // Kapag "false", hindi papayagang makita ang password habang tina-type.
            $input = ['password' => $this->secret('New password', false), 'password_confirmation' => $this->secret('Type it again', false)];
        } catch (RuntimeException) {
            $this->error('This terminal cannot hide what you type. Use a normal SSH terminal.');

            return self::FAILURE;
        }
        $validator = Validator::make($input, ['password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()]],
            ['password.confirmed' => 'The two passwords do not match.']);
        if ($validator->fails()) {
            collect($validator->errors()->all())->each(fn (string $message) => $this->error($message));
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        try {
            $access->resetPassword($admin, $input['password']);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Password changed. This admin was signed out everywhere.');
        $this->line('Next: 1) Sign in at '.route('login').' with the new password.');
        $this->line('      2) If someone else typed the password, change it under Profile.');
        $this->line('      3) The Activity log shows this reset under "Sign-in & security".');

        return self::SUCCESS;
    }
}
