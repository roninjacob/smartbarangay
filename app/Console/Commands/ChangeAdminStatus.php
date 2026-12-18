<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsAdmin;
use App\Services\AdminAccountAccess;
use DomainException;
use Illuminate\Console\Command;

/** SSH command para i-deactivate o i-activate ulit ang isang admin account. */
class ChangeAdminStatus extends Command
{
    use FindsAdmin;

    protected $signature = 'smartbarangay:admin-status
        {email : Email address of the admin}
        {--deactivate : Block this admin and sign them out everywhere}
        {--activate : Let a deactivated admin sign in again}';

    protected $description = 'Deactivate or reactivate an admin account';

    /** Hinahanap ang admin, nagtatanong ng confirmation, tapos pinapalitan ang status niya. */
    public function handle(AdminAccountAccess $access): int
    {
        $activate = (bool) $this->option('activate');
        if ($activate === (bool) $this->option('deactivate')) {
            $this->error('Choose one: --deactivate or --activate.');

            return self::FAILURE;
        }
        if (! $this->consoleReady() || ! ($admin = $this->findAdmin())) {
            return self::FAILURE;
        }

        $this->line('Admin: '.$admin->name.' ('.$admin->email.'), now '.($admin->is_active ? 'active' : 'deactivated').'.');
        if (! $this->confirm($activate ? 'Let this admin sign in again?' : 'Deactivate this admin and sign them out everywhere?')) {
            $this->line('Nothing was changed.');

            return self::SUCCESS;
        }
        try {
            $access->setActive($admin, $activate);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info($activate ? 'Admin activated. They can sign in with their existing password.'
            : 'Admin deactivated and signed out everywhere. Their past records are kept.');
        if ($activate && ! $admin->hasVerifiedEmail()) {
            $this->warn('Their email is not verified yet, so they must verify it before opening the admin pages.');
        }

        return self::SUCCESS;
    }
}
