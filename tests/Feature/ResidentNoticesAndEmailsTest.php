<?php

namespace Tests\Feature;

use App\Enums\NotificationCategory;
use App\Mail\BrandedEmail;
use App\Models\Reservation;
use App\Services\AccountNotifications;
use App\Services\MessageNotifications;
use App\Services\ReservationFollowups;
use App\Services\ReservationNotifications;
use App\Services\ScheduledNotifications;
use App\Support\EmailContent;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Console\Scheduling\Schedule as Scheduler;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\InteractionTestCase;

/** What the resident cannot miss, and the branded emails. */
class ResidentNoticesAndEmailsTest extends InteractionTestCase
{
    use \Tests\Support\ReviewsClosures;
    /** Moves a request to a status the way the office does: the change, its history and its notice in one transaction. */
    private function move(Reservation $reservation, string $to, ?string $message = null, ?string $notes = null): void
    {
        DB::transaction(function () use ($reservation, $to, $message, $notes): void {
            $from = $reservation->status;
            $reservation->forceFill(['status' => $to])->save();
            $history = $reservation->statusHistories()->make(['from_status' => $from, 'to_status' => $to, 'changed_by' => $this->admin->id, 'changed_at' => now('UTC')]);
            $history->forceFill(['resident_message' => $message, 'notes' => $notes])->save();
            app(ReservationNotifications::class)->record($to, $reservation->refresh(), $history);
        });
    }

    /** @return list<string> */
    private function subjects(): array
    {
        return Mail::queued(BrandedEmail::class)->map(fn (BrandedEmail $mail) => $mail->email->subject)->values()->all();
    }

    /** @return array<string, array{string, ?string, ?string, bool, ?string}> */
    public static function outcomes(): array
    {
        return [
            'under review' => ['under_review', null, null, false, null],
            'approved' => ['approved', null, null, false, null],
            'ready for pickup' => ['ready_for_pickup', null, null, true, 'Your Clearance is ready for pickup'],
            'completed' => ['completed', null, null, false, 'Receipt: your Clearance was released'],
            'rejected' => ['rejected', 'Missing proof.', null, true, 'Your Clearance request was not approved'],
            'cancelled by office' => ['cancelled', 'Service paused.', ReservationFollowups::OFFICE_CANCELLED, true, 'Your Clearance request was cancelled by the barangay office'],
        ];
    }

    #[DataProvider('outcomes')]
    public function test_request_changes_reach_the_resident_by_the_right_channel(string $status, ?string $message, ?string $notes, bool $popup, ?string $subject): void
    {
        $reservation = $this->request($status === 'cancelled' ? 'approved' : 'pending');
        $this->move($reservation, $status, $message, $notes);
        $notice = $this->resident->notifications()->sole();
        $this->assertSame($popup, (bool) $notice->important);
        $this->assertSame($subject === null ? [] : [$subject], $this->subjects());
        $home = $this->actingAs($this->resident)->get(route('resident.home'))->assertOk();
        $popup ? $home->assertSee('data-important-notice="'.$notice->id.'"', false) : $home->assertDontSee('data-important-notice', false);
        if ($subject !== null) {
            $html = Mail::queued(BrandedEmail::class)->sole()->render();
            $this->assertStringContainsString(route('resident.reservations.show', $reservation), $html);
            $this->assertStringNotContainsString('SBQ1:', $html);
            $this->assertStringNotContainsString('Old Street', $html);
            if ($message !== null) {
                $this->assertStringContainsString($message, $html);
            }
        }
    }

    public function test_an_important_notice_opens_until_it_is_acknowledged_and_stays_in_the_history(): void
    {
        $this->decide('rejected', 'Not a resident.');
        $notice = $this->resident->notifications()->sole();
        $this->actingAs($this->resident->refresh())->get(route('resident.reservations.index'))->assertSee('data-important-notice', false)->assertSee('Open profile');
        $this->actingAs($this->admin)->post(route('resident.notifications.acknowledge'), ['ids' => [$notice->id]])->assertForbidden();
        $this->actingAs($this->resident)->postJson(route('resident.notifications.acknowledge'), ['ids' => [$notice->id]])->assertOk();
        $this->get(route('resident.home'))->assertDontSee('data-important-notice', false)->assertSee('data-attention-item="rejected"', false);
        $this->assertNull($notice->fresh()->read_at);
        $this->get(route('resident.notifications.index'))->assertSee('Residency Not Approved');
        $this->postJson(route('resident.notifications.acknowledge'), ['ids' => ['x']])->assertStatus(422);
    }

    public function test_opening_the_request_or_the_notification_acknowledges_it(): void
    {
        $first = $this->request('pending');
        $second = $this->request('pending', '2026-11-03');
        $this->move($first, 'rejected', 'No proof.');
        $this->move($second, 'rejected', 'No proof.');
        $this->assertContains('notice', $this->residentItems());
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $first))->assertOk();
        $this->assertSame(1, $this->resident->unacknowledgedNotices()->count());
        $this->post(route('resident.notifications.open', $this->resident->unacknowledgedNotices()->sole()))->assertRedirect(route('resident.reservations.show', $second));
        $this->assertSame(0, $this->resident->unacknowledgedNotices()->count());
        $this->assertNotContains('notice', $this->residentItems());
    }

    public function test_a_closed_day_is_shown_and_emailed(): void
    {
        $reservation = $this->request('approved', '2026-10-30');
        $this->actingAs($this->admin)->saveReviewedClosure(['type' => 'dates', 'start_date' => '2026-10-30', 'reason' => 'Barangay holiday'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Your barangay appointment was cancelled'], $this->subjects());
        $this->actingAs($this->resident)->get(route('resident.home'))->assertSee('data-important-notice', false)
            ->assertDontSee('data-attention-item="schedule_change"', false)->assertSee(route('resident.reservations.book-again', $reservation));
    }

    public function test_residents_turn_off_optional_emails_only(): void
    {
        $this->actingAs($this->resident)->get(route('resident.profile.edit'))->assertSee('id="email-preferences"', false);
        $this->put(route('resident.profile.email-preferences.update'), [])->assertSessionHasNoErrors();
        $this->assertFalse($this->resident->refresh()->email_reminders);
        $this->assertFalse($this->resident->email_office_messages);

        $reservation = $this->request('ready_for_pickup', '2026-10-29');
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->actingAs($this->admin)->post(route('admin.reservations.messages.store', $reservation), ['body' => 'Hello']);
        $this->assertSame([], $this->subjects());
        $this->decide('needs_correction', 'Fix it.', ['birthdate']);
        $this->assertSame(['Please correct your SmartBarangay profile'], $this->subjects());
        $this->assertStringContainsString('Birthdate', Mail::queued(BrandedEmail::class)->sole()->render());

        $this->actingAs($this->resident)->put(route('resident.profile.email-preferences.update'), ['email_reminders' => '1']);
        $this->travel(1)->days();
        $this->request('ready_for_pickup', '2026-10-30');
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->assertContains('Reminder: your barangay appointment is tomorrow', $this->subjects());
    }

    public function test_emails_wait_for_the_commit_and_never_break_the_action(): void
    {
        try {
            DB::transaction(function (): void {
                $this->move($this->request('pending'), 'rejected', 'No proof.');
                Mail::assertNothingQueued();
                throw new RuntimeException('Rolled back.');
            });
        } catch (RuntimeException) {
        }
        Mail::assertNothingQueued();

        $this->mock(Factory::class, fn ($mock) => $mock->shouldReceive('to')->andThrow(new RuntimeException('Mail server is down.')));
        Mail::clearResolvedInstances();
        $reservation = $this->request('pending');
        $this->move($reservation, 'rejected', 'No proof.');
        $this->assertSame('rejected', $reservation->refresh()->status->value);
        $this->assertSame(1, $this->resident->notifications()->count());
    }

    private function setActive(bool $active): TestResponse
    {
        return $this->actingAs($this->admin)->patch(route('admin.users.status', $this->resident), ['expected_is_active' => ! $active, 'is_active' => $active]);
    }

    public function test_account_status_changes_always_email_the_resident(): void
    {
        $this->resident->forceFill(['email_reminders' => false, 'email_office_messages' => false])->save();
        $this->setActive(false)->assertSessionHasNoErrors();
        $this->assertSame(['Your SmartBarangay account was deactivated'], $this->subjects());
        $this->assertSame(0, $this->resident->notifications()->count());
        $this->setActive(true)->assertSessionHasNoErrors();
        $this->assertSame(['Your SmartBarangay account was deactivated', 'Your SmartBarangay account is active again'], $this->subjects());
        $this->assertContains('Account Reactivated', $this->titles($this->resident));
        foreach (['Your SmartBarangay account was deactivated. Please contact the Barangay Calayo office.', 'Your SmartBarangay account is active again.'] as $index => $text) {
            $mail = Mail::queued(BrandedEmail::class)[$index];
            $this->assertStringContainsString($text, $mail->render());
            $this->assertFalse($mail->email->optional);
        }
        // Saving the status it already has is refused and sends nothing.
        $this->actingAs($this->admin)->patch(route('admin.users.status', $this->resident), ['expected_is_active' => false, 'is_active' => true])->assertSessionHasErrors('is_active');
        Mail::assertQueued(BrandedEmail::class, 2);
    }

    public function test_account_emails_wait_for_the_commit_and_never_block_the_status_change(): void
    {
        DB::beginTransaction();
        app(AccountNotifications::class)->deactivated($this->resident);
        Mail::assertNothingQueued();
        DB::rollBack();
        Mail::assertNothingQueued();

        $this->mock(Factory::class, fn ($mock) => $mock->shouldReceive('to')->andThrow(new RuntimeException('Mail server is down.')));
        Mail::clearResolvedInstances();
        $this->setActive(false)->assertSessionHasNoErrors();
        $this->assertFalse($this->resident->refresh()->is_active);
    }

    public function test_the_layout_has_the_logo_a_text_part_and_unsubscribe_only_when_optional(): void
    {
        config(['app.url' => 'https://smartbarangay.test']);
        $essential = new BrandedEmail(new EmailContent('Subject', 'Hello,', ['First line.'], ['Date' => 'Friday'], 'Office words', 'Open', 'https://smartbarangay.test/x'));
        $optional = new BrandedEmail(new EmailContent('Subject', 'Hello,', ['First line.'], optional: true));
        $essential->assertSeeInHtml('https://smartbarangay.test/images/email-logo.png')->assertSeeInHtml('width="48" height="48" alt="SmartBarangay logo"', false);
        $this->assertFileExists(public_path('images/email-logo.png'));
        foreach (['First line.', 'Office words', 'Friday', 'https://smartbarangay.test/x', 'Barangay Calayo, Nasugbu, Batangas'] as $text) {
            $essential->assertSeeInText($text);
        }
        $essential->assertDontSeeInHtml('email-preferences');
        $optional->assertSeeInHtml('email-preferences')->assertSeeInText('email-preferences');
        $this->assertSame([], $essential->headers()->text);
        $this->assertMatchesRegularExpression('~^<mailto:[^>]+>, <https?://[^>]+#email-preferences>$~', $optional->headers()->text['List-Unsubscribe']);
        $this->assertSame(EmailContent::FROM_NAME, $essential->envelope()->from->name);
        $this->assertSame(config('mail.from.address'), $essential->envelope()->from->address);
    }

    public function test_verification_and_reset_emails_use_the_same_layout(): void
    {
        foreach ([(new VerifyEmail)->toMail($this->resident), (new ResetPassword('token'))->toMail($this->resident)] as $mail) {
            $this->assertSame(BrandedEmail::VIEWS, $mail->view);
            $this->assertSame(EmailContent::FROM_NAME, $mail->from[1]);
            $this->assertStringContainsString('images/email-logo.png', view($mail->view[0], $mail->viewData)->render());
        }
    }

    public function test_mail_test_sends_one_sample_and_prints_no_secret(): void
    {
        config(['mail.mailers.smtp.username' => 'secret-user', 'mail.mailers.smtp.password' => 'secret-pass', 'mail.from.address' => 'office@example.test']);
        $this->assertSame(0, Artisan::call('smartbarangay:mail-test', ['email' => 'me@example.test']));
        $output = Artisan::output();
        $this->assertStringContainsString('Mailer: array', $output);
        $this->assertStringContainsString('office@example.test', $output);
        $this->assertStringNotContainsString('secret', $output);
        Mail::assertSent(BrandedEmail::class, 1);
        $this->artisan('smartbarangay:mail-test', ['email' => 'nope'])->assertFailed();
    }

    public function test_profile_correction_reaches_the_mail_transport_without_waiting_for_cron(): void
    {
        config(['mail.work_after_response' => true]);
        Mail::swap(Mail::getFacadeRoot()->manager);
        $this->decide('needs_correction', 'Fix it.', ['birthdate'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $message = $messages->sole()->getOriginalMessage();
        $this->assertSame($this->resident->email, $message->getTo()[0]->getAddress());
        $this->assertSame('Please correct your SmartBarangay profile', $message->getSubject());
        $this->assertStringContainsString('Birthdate', $message->getHtmlBody());
        Artisan::call('queue:work database --queue=emails --once --sleep=0');
        $this->assertCount(1, $messages);
    }

    public function test_reminder_reaches_the_database_worker_once_even_when_scheduled_twice(): void
    {
        Mail::swap(Mail::getFacadeRoot()->manager);
        $this->request('approved', '2026-10-29');
        $this->travelTo(CarbonImmutable::parse('2026-10-28 18:00:00', 'Asia/Manila'));
        Artisan::call('smartbarangay:resident-reminders');
        Artisan::call('smartbarangay:resident-reminders');
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('smartbarangay:mail-status')
            ->expectsOutput('Pending: 1 | Reserved: 0 | Delayed: 0 | Failed: 0')->assertSuccessful();
        Artisan::call('queue:work database --queue=emails --once --sleep=0');
        $this->assertDatabaseCount('jobs', 0);
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('Reminder: your barangay appointment is tomorrow', $message->getSubject());
    }

    public function test_shared_host_scheduler_generates_and_delivers_reminders_without_child_processes(): void
    {
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (function_exists('proc_open') || ! $app->environment('testing') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:' || config('mail.default') !== 'array') exit(11);
Artisan::call('migrate', ['--force' => true]);
Illuminate\Support\Carbon::setTestNow('2026-10-28 10:00:00 UTC');
$resident = App\Models\User::factory()->residencyApproved()->create(['role' => 'resident', 'is_active' => true]);
$service = App\Models\Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
$slot = App\Models\Schedule::create(['date' => '2026-10-29', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5, 'is_active' => true]);
$resident->reservations()->make(['service_id' => $service->id, 'schedule_id' => $slot->id, 'status' => 'approved'])
    ->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => '2026-10-29', 'appointment_start_time' => '09:00:00', 'appointment_end_time' => '10:00:00'])->save();
Artisan::call('schedule:run');
echo Artisan::output();
if (! Cache::has('emails:last-worker') || DB::table('jobs')->count() || DB::table('failed_jobs')->count()) exit(12);
$messages = Mail::mailer('array')->getSymfonyTransport()->messages();
if ($messages->count() !== 1 || $messages->sole()->getOriginalMessage()->getSubject() !== 'Reminder: your barangay appointment is tomorrow') exit(13);
PHP;
        $process = new Process([PHP_BINARY, '-d', 'disable_functions=proc_open,shell_exec,exec,system,passthru', '-r', $script], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '',
            'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'BCRYPT_ROUNDS' => '4',
        ]);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }

    public function test_the_scheduler_sends_waiting_emails_every_minute(): void
    {
        $event = collect(app(Scheduler::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'queue:work'));
        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertStringContainsString('--queue=emails --stop-when-empty', $event->command);
        $this->move($this->request('pending'), 'rejected', 'No proof.');
        Mail::assertQueued(BrandedEmail::class, fn (BrandedEmail $mail) => $mail->queue === 'emails' && $mail->connection === 'database');
    }

    public function test_every_new_notification_type_has_a_category(): void
    {
        foreach ([...MessageNotifications::TYPES, ReservationNotifications::RESIDENT_CHECKED_IN, ...AccountNotifications::RESIDENT_TYPES, ...AccountNotifications::ADMIN_TYPES] as $type) {
            $this->assertNotNull(NotificationCategory::forType($type), $type);
        }
    }
}
