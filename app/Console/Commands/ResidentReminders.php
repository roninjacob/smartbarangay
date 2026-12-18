<?php

namespace App\Console\Commands;

use App\Services\ScheduledNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Tumatakbo araw-araw ng 18:00 (Manila time). In-app notifications; ini-email din ang reminder bago ang araw kung
 * pumayag ang resident.
 */
class ResidentReminders extends Command
{
    protected $signature = 'smartbarangay:resident-reminders';

    protected $description = 'Remind residents of tomorrow\'s appointment and of documents not collected';

    /** Nagpapadala ng reminders para sa appointments bukas at sa mga request na may kulang. */
    public function handle(ScheduledNotifications $notifications): int
    {
        $created = $notifications->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->info('Appointment reminders created: '.$created['tomorrow']);
        $this->info('Pickup reminders created: '.$created['uncollected']);

        return self::SUCCESS;
    }
}
