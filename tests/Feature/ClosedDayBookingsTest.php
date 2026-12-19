<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Mail\BrandedEmail;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Models\Service;
use App\Models\User;
use App\Services\ActivityRecorder;
use App\Services\QrTicketIssuer;
use App\Services\ReservationFollowups;
use App\Services\ScheduleCalendar;
use App\Services\ScheduleCalendarChanges;
use App\Services\ScheduleChangeNotices;
use App\Services\ScheduledNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\RecordsCheckIn;
use Tests\TestCase;

/** Closing a day cancels its bookings, tells each resident once, and lets them book again. */
class ClosedDayBookingsTest extends TestCase
{
    use \Tests\Support\ReviewsClosures;
    use RecordsCheckIn;

    private const REASON = 'Typhoon signal no. 3 in Nasugbu';

    private User $admin;

    private User $resident;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'scheduling.max_days_ahead' => 60]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        Storage::fake('local');
        Mail::fake();
        // Thursday, 10:00 Philippine time.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->resident = $this->resident('Maria Santos');
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '50.00', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function resident(string $name): User
    {
        return User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => $name]);
    }

    private function slot(string $date, string $start = '09:00:00', string $end = '12:00:00', int $capacity = 5): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => $capacity, 'is_active' => true]);
    }

    private function booking(Schedule $slot, string $status = 'pending', ?User $owner = null, ?Service $service = null): Reservation
    {
        $owner ??= $this->resident;
        $reservation = $owner->reservations()->make(['service_id' => ($service ?? $this->service)->id, 'schedule_id' => $slot->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => '50.00', 'appointment_date' => $slot->date->toDateString(), 'appointment_start_time' => $slot->start_time,
            'appointment_end_time' => $slot->end_time, 'resident_snapshot' => ['resident_name' => $owner->name, 'resident_contact' => null]])->save();
        if (in_array($status, ['approved', 'ready_for_pickup'], true)) {
            app(QrTicketIssuer::class)->issue($reservation);
        }

        return $reservation->refresh();
    }

    private function pay(Reservation $reservation): void
    {
        ReservationPayment::unguarded(fn () => $reservation->payment()->create(['amount' => '50.00', 'recorded_by' => $this->admin->id, 'paid_at' => now('UTC')]));
    }

    private function close(string $start, ?string $end = null, string $reason = self::REASON)
    {
        $data = array_filter(['type' => 'dates', 'start_date' => $start, 'end_date' => $end, 'reason' => $reason]);
        return $this->actingAs($this->admin)->saveReviewedClosure($data);
    }

    public function test_closing_fails_if_another_resident_booked_after_review(): void
    {
        $slot = $this->slot('2026-12-14', capacity: 2);
        $one = $this->booking($slot);
        $data = ['type' => 'dates', 'start_date' => '2026-12-14', 'reason' => self::REASON];
        $preview = $this->actingAs($this->admin)->post(route('admin.schedules.closures.impact'), $data)->assertOk();
        $two = $this->booking($slot, 'approved', $this->resident('Jose Rizal'));
        $this->post(route('admin.schedules.closures.store'), $data + ['impact_revision' => $preview->viewData('revision')])
            ->assertSessionHasErrors('reason');
        $this->assertSame('pending', $one->fresh()->status->value);
        $this->assertSame('approved', $two->fresh()->status->value);
        $this->assertDatabaseMissing('schedule_closures', ['reason' => self::REASON]);
    }

    public function test_closing_a_day_cancels_its_bookings_and_tells_each_resident_once(): void
    {
        $slot = $this->slot('2026-12-14', capacity: 2);
        $pending = $this->booking($slot);
        $other = $this->resident('Jose Rizal');
        $approved = $this->booking($slot, 'approved', $other);
        $elsewhere = $this->booking($this->slot('2026-12-15'), service: Service::create(['name' => 'Indigency', 'fee_amount' => '0.00']));

        $this->close('2026-12-14')->assertSessionHasNoErrors()->assertSessionHas('status', 'Closed: Dec 14, 2026. 2 bookings were cancelled and the residents were told.');

        $this->assertSame(['cancelled', 'cancelled', 'pending'], array_map(fn ($r) => $r->fresh()->status->value, [$pending, $approved, $elsewhere]));
        $history = $approved->statusHistories()->latest('id')->first();
        $this->assertSame([ReservationStatus::Approved, ReservationFollowups::OFFICE_CANCELLED, $this->admin->id], [$history->from_status, $history->notes, $history->changed_by]);
        $this->assertStringContainsString(self::REASON, $history->resident_message);
        $this->assertSame([0, 2], [Reservation::occupyingSlot()->where('schedule_id', $slot->id)->count(), $slot->fresh()->capacity]);
        $this->assertTrue($slot->fresh()->is_active);

        $message = 'Your appointment on December 14, 2026 was cancelled because the barangay office is closed ('.self::REASON.'). Please book again.';
        foreach ([[$this->resident, $pending], [$other, $approved]] as [$owner, $reservation]) {
            $notice = $owner->notifications()->sole();
            $this->assertSame([$message, true, $reservation->id], [$notice->data['message'], (bool) $notice->important, $notice->data['reservation_id']]);
            $mail = Mail::queued(BrandedEmail::class, fn (BrandedEmail $mail) => $mail->hasTo($owner->email))->sole()->render();
            $this->assertStringContainsString('Book again', $mail);
            $this->assertStringContainsString(route('resident.reservations.book-again', $reservation), $mail);
            $this->assertStringContainsString(self::REASON, $mail);
        }
        Mail::assertQueuedCount(2);
        $this->assertSame(0, $this->admin->notifications()->count());

        // The QR ticket is denied like for any cancelled request.
        $scan = $this->actingAs($this->admin)->postJson('/admin/qr-verification', ['payload' => $approved->qrTicket->encodedPayload()])->json();
        $this->assertSame([false, 'not_eligible'], [$scan['valid'], $scan['reason']]);

        $this->actingAs($this->resident)->get(route('resident.home'))->assertOk()->assertSee('data-important-notice', false)
            ->assertSee(route('resident.reservations.book-again', $pending))->assertDontSee('data-attention-item="schedule_change"', false);
        $this->get(route('resident.reservations.show', $pending))->assertOk()->assertSee('Book again')->assertSee(self::REASON)->assertDontSee('data-schedule-notice', false);
    }

    public function test_a_payment_check_in_or_finished_session_is_left_for_the_admin(): void
    {
        $today = $this->slot('2026-12-10', '08:00:00', '09:00:00');
        $running = $this->slot('2026-12-10', '09:00:00', '12:00:00');
        $ended = $this->booking($today, 'approved', $this->resident('Ended One'));
        $paid = $this->booking($running, 'approved', $this->resident('Paid One'));
        $this->pay($paid);
        $arrived = $this->booking($running, 'ready_for_pickup', $this->resident('Arrived One'));
        $this->recordCheckIn($arrived);
        $open = $this->booking($running, 'approved', $this->resident('Still Coming'));

        $html = $this->actingAs($this->admin)->post(route('admin.schedules.closures.impact'), ['type' => 'dates', 'start_date' => '2026-12-10', 'reason' => self::REASON])->assertOk()
            ->assertSee('Close Dec 10, 2026?')->assertSee('1 booking will be cancelled')->assertSee('Payment recorded')->assertSee('Checked in')->assertSee('Session already ended')->getContent();
        $this->assertSame(1, substr_count(explode('data-impact-kept', $html)[0], '<li>'));
        $this->assertSame([0, 'approved'], [ScheduleClosure::count(), $open->fresh()->status->value]);

        $this->close('2026-12-10')->assertSessionHas('status', 'Closed: Dec 10, 2026. 1 booking was cancelled and the resident was told. 3 requests were not cancelled; see Needs action.');
        $this->assertSame(['approved', 'approved', 'ready_for_pickup', 'cancelled'], array_map(fn ($r) => $r->fresh()->status->value, [$ended, $paid, $arrived, $open]));
        $this->assertSame([1, 0, 0], array_map(fn ($r) => $r->user->notifications()->where('type', ScheduleChangeNotices::TYPE)->count(), [$paid, $arrived, $ended]));

        $this->actingAs($this->admin)->get(route('admin.schedules.calendar', ['date' => '2026-12-10']))->assertOk()
            ->assertSee(ScheduleCalendar::REASON_CLOSED)->assertSee('data-needs-action', false)->assertSee('Paid One');
        $log = AuditLog::where('action', 'created_schedule_closure')->sole();
        $this->assertSame([1, [$open->id], 3], [$log->new_values['bookings_cancelled'], $log->new_values['cancelled_requests'], count($log->new_values['kept_requests'])]);
        $this->get(route('admin.activity-log.index'))->assertOk()->assertSee('1 booking cancelled.')->assertSee('3 left for the office to handle.')->assertSee(self::REASON);
    }

    public function test_one_resident_with_several_requests_gets_one_notice_and_one_email(): void
    {
        $indigency = Service::create(['name' => 'Indigency', 'fee_amount' => '0.00']);
        $first = $this->booking($this->slot('2026-12-14'));
        $second = $this->booking($this->slot('2026-12-15'), 'approved', service: $indigency);
        $this->close('2026-12-14', '2026-12-16')->assertSessionHasNoErrors();

        $notice = $this->resident->notifications()->sole();
        $this->assertStringContainsString('Your 2 appointments (Barangay Clearance on Dec 14, 2026; Indigency on Dec 15, 2026) were cancelled', $notice->data['message']);
        Mail::assertQueuedCount(1);
        $this->actingAs($this->resident)->get(route('resident.home'))->assertSee('Book Barangay Clearance again')->assertSee('Book Indigency again');
        $this->get(route('resident.notifications.index'))->assertOk()->assertSee(route('resident.reservations.book-again', $second));
        // Reading either request settles the pop-up.
        $this->get(route('resident.reservations.show', $second))->assertOk();
        $this->assertSame(0, $this->resident->unacknowledgedNotices()->count());
        $this->assertSame('cancelled', $first->fresh()->status->value);
    }

    public function test_residents_need_a_real_reason_but_an_empty_day_closes_with_a_short_one(): void
    {
        $reservation = $this->booking($this->slot('2026-12-14'));
        $this->close('2026-12-14', reason: 'Holiday')->assertSessionHasErrorsIn('closure', ['reason']);
        $this->assertSame([0, 'pending'], [ScheduleClosure::count(), $reservation->fresh()->status->value]);
        $this->close('2026-12-25', reason: 'Pasko')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.schedules.closures.impact'), ['type' => 'dates', 'start_date' => '2026-12-30', 'reason' => 'Rizal'])->assertNoContent();
        $this->actingAs($this->resident)->post(route('admin.schedules.closures.impact'), ['type' => 'dates', 'start_date' => '2026-12-14', 'reason' => self::REASON])->assertForbidden();
    }

    public function test_a_pending_cancellation_request_is_closed_with_the_booking(): void
    {
        $reservation = $this->booking($this->slot('2026-12-14'), 'approved');
        $this->actingAs($this->resident)->post(route('resident.reservations.cancellation-requests.store', $reservation), ['reason' => 'I will be out of town.', 'confirm_request' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, $reservation->cancellationRequests()->where('status', 'pending')->count());
        $this->close('2026-12-14')->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $reservation->fresh()->status->value);
        $this->assertSame(0, $reservation->cancellationRequests()->where('status', 'pending')->count());
        $this->assertSame(1, $this->resident->notifications()->where('important', true)->count());
    }

    public function test_everything_is_undone_together_when_the_closing_fails(): void
    {
        $reservation = $this->booking($this->slot('2026-12-14'), 'approved');
        $this->app->bind(ActivityRecorder::class, fn () => throw new RuntimeException('log failed'));
        try {
            app(ScheduleCalendarChanges::class)->addClosure($this->admin, ['type' => 'dates', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'weekdays' => null, 'reason' => self::REASON]);
            $this->fail('The closing should have failed.');
        } catch (RuntimeException) {
        }
        $this->assertSame(['approved', 0, 0], [$reservation->fresh()->status->value, ScheduleClosure::count(), $this->resident->notifications()->count()]);
        Mail::assertNothingQueued();
    }

    public function test_weekly_closures_and_removed_open_days_cancel_the_same_way(): void
    {
        $sunday = $this->booking($this->slot('2026-12-13'), 'approved');
        $openSunday = $this->booking($this->slot('2026-12-20'), owner: $this->resident('Open Sunday'));
        $openDay = new ScheduleOpenDay;
        $openDay->forceFill(['date' => '2026-12-20', 'created_by' => $this->admin->id])->save();

        $result = app(ScheduleCalendarChanges::class)->addClosure($this->admin, ['type' => 'weekly', 'weekdays' => [0], 'start_date' => '2026-12-10', 'end_date' => null, 'reason' => 'No office on Sundays']);
        $this->assertSame([[$sunday->id], []], [$result['cancelled'], $result['kept']]);
        $this->assertSame('pending', $openSunday->fresh()->status->value);

        $preview = $this->actingAs($this->admin)->delete(route('admin.schedules.open-days.impact', $openDay))->assertOk()->assertSee('Open Sunday');
        $this->delete(route('admin.schedules.open-days.destroy', $openDay), ['impact_revision' => $preview->viewData('revision')])->assertSessionHas('status', 'Open day removed. 1 booking was cancelled and the resident was told.');
        $this->assertSame('cancelled', $openSunday->fresh()->status->value);
        $this->assertStringContainsString('No office on Sundays', $openSunday->user->notifications()->sole()->data['message']);
    }

    public function test_no_reminder_goes_out_for_a_cancelled_appointment(): void
    {
        $this->booking($this->slot('2026-12-14'), 'approved');
        $this->close('2026-12-14');
        $this->travelTo(CarbonImmutable::parse('2026-12-13 18:00:00', 'Asia/Manila'));
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->assertSame(1, $this->resident->notifications()->count());
    }

    public function test_the_day_panel_asks_for_the_list_first(): void
    {
        $this->booking($this->slot('2026-12-14'));
        $this->actingAs($this->admin)->get(route('admin.schedules.calendar', ['date' => '2026-12-14']))->assertOk()
            ->assertSee('data-impact="'.route('admin.schedules.closures.impact').'"', false)->assertSee('minlength="10"', false)->assertSee('1 active booking. Unless already paid or checked in, it will be cancelled');
        $this->get(route('admin.schedules.calendar', ['date' => '2026-12-16']))->assertOk()->assertSee('No active bookings on this day.')->assertDontSee('minlength="10"', false);
    }

    // Book again

    public function test_book_again_keeps_every_normal_booking_rule(): void
    {
        $reservation = $this->booking($this->slot('2026-12-14'));
        $url = route('resident.reservations.book-again', $reservation);
        $this->get($url)->assertRedirect(route('login'));
        // Only the owner, and only a cancelled request.
        $this->actingAs($this->resident('Someone Else'))->get($url)->assertNotFound();
        $this->actingAs($this->resident)->get($url)->assertRedirect(route('resident.reservations.show', $reservation))->assertSessionHasErrors('reservation');
        $this->assertNull(session('reservation_wizard'));

        $this->close('2026-12-14');
        $this->actingAs($this->resident)->get($url)->assertRedirect(route('resident.reservations.requirements'));
        $this->assertSame([$this->service->id, $reservation->id], [session('reservation_wizard.service_id'), session('reservation_wizard.book_again_of')]);
        $this->assertSame([0, 1], [$this->resident->unacknowledgedNotices()->count(), Reservation::count()]);
        $this->get(route('resident.reservations.requirements'))->assertOk()->assertSee('Booking again.');

        // A closed day, a full session and one that already started are still refused.
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])->assertRedirect(route('resident.reservations.schedule'));
        $full = $this->slot('2026-12-16', capacity: 1);
        $this->booking($full, owner: $this->resident('First Comer'));
        foreach ([$reservation->schedule_id, $full->id, $this->slot('2026-12-10', '08:00:00', '09:00:00')->id] as $slotId) {
            $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $slotId])->assertSessionHasErrors();
        }
        // An active request for the same service blocks another one.
        $this->booking($this->slot('2026-12-17'));
        $this->get($url)->assertSessionHasErrors();
        $this->assertSame(3, Reservation::count());
    }

    public function test_book_again_explains_residency_and_files(): void
    {
        $this->service->serviceRequirements()->create(['name' => 'Valid ID', 'is_required' => true]);
        $reservation = $this->booking($this->slot('2026-12-14'));
        $this->close('2026-12-14');
        $this->resident->forceFill(['residency_status' => ResidencyStatus::NeedsCorrection])->save();
        $this->actingAs($this->resident->refresh())->get(route('resident.reservations.book-again', $reservation))
            ->assertRedirect(route('resident.reservations.show', $reservation))->assertSessionHasErrors(['reservation' => ResidencyStatus::BLOCKED_MESSAGE]);

        $this->resident->forceFill(['residency_status' => ResidencyStatus::Approved])->save();
        $slot = $this->slot('2026-12-17');
        $this->actingAs($this->resident->refresh())->get(route('resident.reservations.book-again', $reservation))->assertRedirect(route('resident.reservations.requirements'));
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])->assertSessionHasNoErrors();
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $slot->id])->assertRedirect(route('resident.reservations.confirm'));
        $this->get(route('resident.reservations.confirm'))->assertOk()->assertSee('data-files-again', false)->assertSee('Please attach your files again.');
    }
}
