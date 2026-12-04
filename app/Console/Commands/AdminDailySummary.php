<?php

namespace App\Console\Commands;

use App\Services\AdminAttention;
use App\Services\ScheduledNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Scheduled daily at 07:00 Asia/Manila (routes/console.php). In-app notification only; never email. */
class AdminDailySummary extends Command
{
    protected $signature = 'smartbarangay:admin-daily-summary';

    protected $description = 'Send each admin one in-app summary of what needs attention today';

    public function handle(ScheduledNotifications $notifications, AdminAttention $attention): int
    {
        $created = $notifications->adminDailySummary($attention, CarbonImmutable::now('Asia/Manila'));
        $this->info('Admin summaries created: '.$created);

        return self::SUCCESS;
    }
}
