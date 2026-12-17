<?php

use App\Services\CanonicalDocumentPreview;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('smartbarangay:sync-office-hours')
    ->dailyAt('00:30')->timezone('Asia/Manila')->withoutOverlapping();

// Real deletion (08C), as the Privacy Notice says. Run the command by hand without --execute to only count.
Schedule::command('smartbarangay:cleanup-unverified-users --execute')
    ->dailyAt('02:00')->timezone('Asia/Manila')->withoutOverlapping();

Artisan::command('smartbarangay:cleanup-document-previews', function () {
    $this->info(app(CanonicalDocumentPreview::class)->cleanup().' expired preview files removed.');
})->purpose('Remove private temporary previews older than one day');

Schedule::command('smartbarangay:cleanup-document-previews')
    ->dailyAt('02:20')->timezone('Asia/Manila')->withoutOverlapping();

Schedule::command('auth:clear-resets')
    ->dailyAt('02:10')->timezone('Asia/Manila')->withoutOverlapping();

Schedule::command('smartbarangay:admin-daily-summary')
    ->dailyAt('07:00')->timezone('Asia/Manila')->withoutOverlapping();

Schedule::command('smartbarangay:resident-reminders')
    ->dailyAt('18:00')->timezone('Asia/Manila')->withoutOverlapping();

Schedule::command('smartbarangay:prune-iot-nonces')->hourly()->withoutOverlapping()
    ->when(fn () => (bool) config('iot.enabled'));

Schedule::command('smartbarangay:prune-iot-scanner-state')->everyMinute()->withoutOverlapping()
    ->when(fn () => (bool) config('iot.enabled'));

// Last on purpose: sends the waiting emails (ResidentEmails) for at most 50 seconds, then stops. No worker has to
// keep running, which shared hosting does not allow.
Schedule::command('queue:work database --queue=emails --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()->withoutOverlapping(5);

Schedule::command('queue:prune-failed --hours=720')
    ->dailyAt('02:30')->timezone('Asia/Manila')->withoutOverlapping();
