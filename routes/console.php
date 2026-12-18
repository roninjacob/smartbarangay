<?php

// Scheduled tasks (cron) ng app.
use App\Services\CanonicalDocumentPreview;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('smartbarangay:sync-office-hours')
    ->dailyAt('00:30')->timezone('Asia/Manila')->withoutOverlapping();

// Totoong pagbura, gaya ng sinasabi ng Privacy Notice. Patakbuhin nang mano-mano nang walang --execute para bilangin
// lang.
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

// Huli talaga ito: pinapadala ang naghihintay na emails (ResidentEmails) nang hanggang 50 segundo, tapos titigil.
// Walang worker na kailangang laging tumatakbo, dahil bawal iyon sa shared hosting.
Schedule::command('queue:work database --queue=emails --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()->withoutOverlapping(5);

Schedule::command('queue:prune-failed --hours=720')
    ->dailyAt('02:30')->timezone('Asia/Manila')->withoutOverlapping();
