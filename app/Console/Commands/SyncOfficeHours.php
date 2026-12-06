<?php

namespace App\Console\Commands;

use App\Services\OfficeHoursSessions;
use Illuminate\Console\Command;

/**
 * Scheduled daily at 00:30 Asia/Manila (routes/console.php). Adds the office-hours sessions that are missing
 * for the booking window; existing sessions, closed days and hand-made slots are left alone, so it is safe to
 * run again. It writes no audit row (audit rows need an admin); the counts are printed instead.
 */
class SyncOfficeHours extends Command
{
    protected $signature = 'smartbarangay:sync-office-hours';

    protected $description = 'Add missing office-hours sessions for the booking window';

    public function handle(OfficeHoursSessions $sessions): int
    {
        $counts = $sessions->fill();
        $this->info('Sessions added: '.$counts['created']);

        return self::SUCCESS;
    }
}
