<?php

namespace App\Console\Commands;

use App\Services\AdminAttention;
use App\Services\ScheduledNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Tumatakbo araw-araw ng 07:00 (Manila time, nasa routes/console.php). In-app notification lang ito, walang email. */
class AdminDailySummary extends Command
{
    protected $signature = 'smartbarangay:admin-daily-summary';

    protected $description = 'Send each admin one in-app summary of what needs attention today';

    /** Gumagawa ng daily summary para sa bawat admin galing sa mga "needs attention" na bilang. */
    public function handle(ScheduledNotifications $notifications, AdminAttention $attention): int
    {
        $created = $notifications->adminDailySummary($attention, CarbonImmutable::now('Asia/Manila'));
        $this->info('Admin summaries created: '.$created);

        return self::SUCCESS;
    }
}
