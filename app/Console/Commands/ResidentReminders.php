<?php

namespace App\Console\Commands;

use App\Services\ScheduledNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Scheduled daily at 18:00 Asia/Manila (routes/console.php). In-app notifications only; never email. */
class ResidentReminders extends Command
{
    protected $signature = 'smartbarangay:resident-reminders';

    protected $description = 'Remind residents of tomorrow\'s appointment and of documents not collected';

    public function handle(ScheduledNotifications $notifications): int
    {
        $created = $notifications->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->info('Appointment reminders created: '.$created['tomorrow']);
        $this->info('Pickup reminders created: '.$created['uncollected']);

        return self::SUCCESS;
    }
}
