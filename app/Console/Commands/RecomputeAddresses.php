<?php

namespace App\Console\Commands;

use App\Models\ResidentProfile;
use App\Models\User;
use App\Services\ResidentIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Inuulit ang pagbuo ng users.address para sa residents na may sitio. Dry run muna by default. Hindi ginagalaw ang
 * residency, snapshots ng request at certificates, at bilang lang ang ipinapakita.
 */
class RecomputeAddresses extends Command
{
    protected $signature = 'smartbarangay:recompute-addresses {--execute : Save the recomputed addresses}';

    protected $description = 'Recompute the recorded address of residents who chose a sitio (dry run unless --execute)';

    /** Binubuo ulit ang address ng bawat resident; sine-save lang kapag may --execute. */
    public function handle(): int
    {
        $execute = (bool) $this->option('execute');
        $checked = 0;
        $changed = 0;

        $run = function () use ($execute, &$checked, &$changed) {
            ResidentProfile::withSitio()->orderBy('id')->chunkById(200, function ($profiles) use ($execute, &$checked, &$changed) {
                foreach ($profiles as $profile) {
                    $user = $execute ? User::whereKey($profile->user_id)->lockForUpdate()->first() : User::find($profile->user_id, ['id', 'address']);
                    if (! $user) {
                        continue;
                    }
                    $checked++;
                    $address = ResidentIdentity::address($profile);
                    if ($user->address === $address) {
                        continue;
                    }
                    $changed++;
                    if ($execute) {
                        // Address column lang; walang timestamps, residency o snapshots.
                        $user->timestamps = false;
                        $user->forceFill(['address' => $address])->save();
                    }
                }
            });
        };
        $execute ? DB::transaction($run) : $run();

        $this->info('Residents with a sitio checked: '.$checked);
        $this->info(($execute ? 'Addresses updated: ' : 'Addresses that would change: ').$changed);
        if (! $execute) {
            $this->line('Dry run: nothing was saved. Run again with --execute to save.');
        }

        return self::SUCCESS;
    }
}
