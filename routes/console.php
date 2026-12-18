<?php

// Scheduled tasks (cron) ng app.
use App\Services\CanonicalDocumentPreview;
use App\Services\ResidentEmails;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;

// On shared hosts that disable child processes, run the same Artisan command
// in this scheduler process. Named callbacks keep separate overlap locks.
$scheduleCommand = static function (string $command) {
    if (function_exists('proc_open')) {
        return Schedule::command($command);
    }

    return Schedule::call(static fn () => Artisan::call($command) === 0)->name($command);
};

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$scheduleCommand('smartbarangay:sync-office-hours')
    ->dailyAt('00:30')->timezone('Asia/Manila')->withoutOverlapping();

// Totoong pagbura, gaya ng sinasabi ng Privacy Notice. Patakbuhin nang mano-mano nang walang --execute para bilangin
// lang.
$scheduleCommand('smartbarangay:cleanup-unverified-users --execute')
    ->dailyAt('02:00')->timezone('Asia/Manila')->withoutOverlapping();

Artisan::command('smartbarangay:cleanup-document-previews', function () {
    $this->info(app(CanonicalDocumentPreview::class)->cleanup().' expired preview files removed.');
})->purpose('Remove private temporary previews older than one day');

$scheduleCommand('smartbarangay:cleanup-document-previews')
    ->dailyAt('02:20')->timezone('Asia/Manila')->withoutOverlapping();

$scheduleCommand('auth:clear-resets')
    ->dailyAt('02:10')->timezone('Asia/Manila')->withoutOverlapping();

$scheduleCommand('smartbarangay:admin-daily-summary')
    ->dailyAt('07:00')->timezone('Asia/Manila')->withoutOverlapping();

$scheduleCommand('smartbarangay:resident-reminders')
    ->dailyAt('18:00')->timezone('Asia/Manila')->withoutOverlapping();

$scheduleCommand('smartbarangay:prune-iot-nonces')->hourly()->withoutOverlapping()
    ->when(fn () => (bool) config('iot.enabled'));

$scheduleCommand('smartbarangay:prune-iot-scanner-state')->everyMinute()->withoutOverlapping()
    ->when(fn () => (bool) config('iot.enabled'));

// Huli talaga ito: pinapadala ang naghihintay na emails (ResidentEmails) nang hanggang 50 segundo, tapos titigil.
// Walang worker na kailangang laging tumatakbo, dahil bawal iyon sa shared hosting.
$scheduleCommand('queue:work database --queue=emails --stop-when-empty --tries=3 --max-time=50 --sleep=0')
    ->everyMinute()->withoutOverlapping(5)
    ->onSuccess(fn () => Cache::put('emails:last-worker', now()->timestamp, 86400));

Artisan::command('smartbarangay:mail-status', function () {
    $queue = Queue::connection('database');
    $name = ResidentEmails::QUEUE;
    $last = Cache::get('emails:last-worker');
    $oldest = $queue->creationTimeOfOldestPendingJob($name);
    $failed = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))
        ->where('queue', $name)->count();
    $this->line('Mailer: '.config('mail.default'));
    $this->line('After-response worker: '.(config('mail.work_after_response') ? 'on' : 'off'));
    $this->line('Last successful scheduled worker: '.($last ? (now()->timestamp - $last).'s ago' : 'unknown'));
    $this->line('Pending: '.$queue->pendingSize($name).' | Reserved: '.$queue->reservedSize($name)
        .' | Delayed: '.$queue->delayedSize($name).' | Failed: '.$failed);
    if ($oldest !== null) {
        $this->line('Oldest pending job available for '.(now()->timestamp - $oldest).'s');
    }
})->purpose('Check resident email processing without sending mail or displaying personal data');

$scheduleCommand('queue:prune-failed --hours=720')
    ->dailyAt('02:30')->timezone('Asia/Manila')->withoutOverlapping();
