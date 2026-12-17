<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Resident\ReservationController;
use App\Models\CheckinLog;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\CheckInReservations;
use App\Services\QrTicketIssuer;
use App\Services\QrTicketVerifier;
use App\Services\ReservationFollowups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookingSafetyTest extends TestCase
{
    private User $resident;

    private User $admin;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        Storage::fake('local');
        // 2026-10-28 14:00 Manila.
        $this->travelTo(CarbonImmutable::parse('2026-10-28 14:00:00', 'Asia/Manila'));
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    private function schedule(string $date, string $start = '09:00', int $capacity = 5): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => sprintf('%02d:00:00', (int) $start + 1), 'capacity' => $capacity, 'is_active' => true]);
    }

    /** A reservation with a preserved appointment snapshot; Approved and Ready for Pickup get a QR ticket. */
    private function reservation(string $status, ?Schedule $schedule = null, ?Service $service = null, ?User $owner = null): Reservation
    {
        $schedule ??= $this->schedule('2026-10-27', sprintf('%02d:00', 8 + Schedule::count()));
        $reservation = ($owner ?? $this->resident)->reservations()->make(['service_id' => ($service ?? $this->service)->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => $schedule->date->toDateString(),
            'appointment_start_time' => $schedule->start_time, 'appointment_end_time' => $schedule->end_time])->save();
        if (in_array($status, ['approved', 'ready_for_pickup'], true)) {
            app(QrTicketIssuer::class)->issue($reservation);
        }

        return $reservation->refresh();
    }

    private function startWizard(?Service $service = null): void
    {
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => ($service ?? $this->service)->id])
            ->assertRedirect(route('resident.reservations.requirements'));
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])->assertRedirect();
    }

    private function finishWizard(Schedule $schedule)
    {
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $schedule->id])->assertRedirect(route('resident.reservations.confirm'));

        return $this->post(route('resident.reservations.store'), ['confirmation_token' => session('reservation_wizard.confirmation_token')]);
    }

    private function officeCancel(Reservation $r, array $overrides = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.reservations.office-cancel.store', $r),
            [...['reason' => 'A submitted requirement could not be verified.', 'expected_status' => $r->fresh()->status->value, 'confirm_office_cancel' => '1'], ...$overrides]);
    }

    // 1. One active request per service

    public function test_active_request_blocks_the_same_service_on_another_schedule_at_service_selection(): void
    {
        $active = $this->reservation('pending', $this->schedule('2026-10-30'));
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id])
            ->assertRedirect(route('resident.reservations.create'))
            ->assertSessionHasErrors(['reservation' => ReservationController::activeRequestMessage($active->id)]);
        $this->assertNull(session('reservation_wizard'));
        $this->assertSame(1, Reservation::count());
    }

    public function test_active_request_is_rechecked_at_final_submit(): void
    {
        $other = $this->schedule('2026-10-31');
        $this->startWizard();
        // Another session submits a request for the same service on a different schedule meanwhile.
        $active = $this->reservation('under_review', $this->schedule('2026-10-30'));
        $this->finishWizard($other)->assertSessionHasErrors(['reservation' => ReservationController::activeRequestMessage($active->id)]);
        $this->assertSame(1, Reservation::count());
    }

    public static function closedStatuses(): array
    {
        return [['cancelled'], ['rejected'], ['completed']];
    }

    #[DataProvider('closedStatuses')]
    public function test_closed_requests_never_block_a_new_request(string $status): void
    {
        $this->reservation($status, $this->schedule('2026-10-30'));
        $this->startWizard();
        $this->finishWizard($this->schedule('2026-10-31'))->assertSessionHasNoErrors()->assertRedirect(route('resident.home'));
        $this->assertSame(ReservationStatus::Pending, Reservation::latest('id')->first()->status);
    }

    public function test_active_request_for_a_different_service_does_not_block(): void
    {
        $this->reservation('approved', $this->schedule('2026-10-30'), Service::create(['name' => 'Indigency', 'fee_amount' => '0.00', 'is_active' => true]));
        $this->startWizard();
        $this->finishWizard($this->schedule('2026-10-31'))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->resident->reservations()->count());
    }

    public function test_step_one_marks_the_service_as_active_request_and_disables_it(): void
    {
        $active = $this->reservation('ready_for_pickup', $this->schedule('2026-10-30'));
        $free = Service::create(['name' => 'Indigency', 'fee_amount' => '0.00', 'is_active' => true]);
        $html = $this->actingAs($this->resident)->get(route('resident.reservations.create'))->assertOk()
            ->assertSee('Active request')->assertSee(route('resident.reservations.show', $active), false)->getContent();
        $this->assertMatchesRegularExpression('/id="service-'.$this->service->id.'"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="service-'.$free->id.'"[^>]*disabled/', $html);
    }

    // 2. Cancel by office

    public static function cancellableStatuses(): array
    {
        return [['approved'], ['ready_for_pickup']];
    }

    #[DataProvider('cancellableStatuses')]
    public function test_office_cancel_cancels_frees_the_slot_invalidates_qr_and_notifies(string $status): void
    {
        $schedule = $this->schedule('2026-10-30', '09:00', 1);
        $r = $this->reservation($status, $schedule);
        $payload = $r->qrTicket->encodedPayload();
        $qr = $r->qrTicket->getAttributes();
        $this->assertSame(0, $schedule->remainingSlots());

        $this->officeCancel($r)->assertRedirect(route('admin.reservations.show', $r))->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Request cancelled by the office. The slot is free and the resident was notified.');

        $r->refresh();
        $this->assertSame(ReservationStatus::Cancelled, $r->status);
        $history = $r->statusHistories()->sole();
        $this->assertSame(ReservationStatus::from($status), $history->from_status);
        $this->assertSame('Cancelled by office', $history->notes);
        $this->assertSame('A submitted requirement could not be verified.', $history->resident_message);
        $this->assertSame($this->admin->id, $history->changed_by);
        $this->assertSame(1, $schedule->fresh()->remainingSlots());
        $this->assertSame('not_eligible', app(QrTicketVerifier::class)->verify($payload)['reason']);
        $this->assertSame($qr, $r->qrTicket()->first()->getAttributes());

        $notice = $this->resident->notifications()->sole();
        $this->assertSame('resident.request_cancelled', $notice->type);
        $this->assertSame('status:'.$history->id, $notice->event_key);
        $this->assertSame('Your Clearance request #'.$r->id.' was cancelled by the barangay office. Reason: A submitted requirement could not be verified. You can submit a new request if you still need it.',
            $notice->data['message']);
        $adminNotice = $this->admin->notifications()->sole();
        $this->assertSame('admin.resident_cancelled', $adminNotice->type);
        $this->assertSame('Clearance request #'.$r->id.' was cancelled by the office.', $adminNotice->data['message']);

        // The resident can book the same service again.
        $this->startWizard();
        $this->finishWizard($this->schedule('2026-10-31'))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->resident->reservations()->count());
    }

    public static function blockedOfficeCancels(): array
    {
        return [
            'pending' => ['pending', 'Available only for an Approved or Ready for Pickup request.'],
            'under review' => ['under_review', 'Available only for an Approved or Ready for Pickup request.'],
            'completed' => ['completed', 'Available only for an Approved or Ready for Pickup request.'],
            'rejected' => ['rejected', 'Available only for an Approved or Ready for Pickup request.'],
            'cancelled' => ['cancelled', 'Available only for an Approved or Ready for Pickup request.'],
            'check-in recorded' => ['checked_in', 'Check-in is already recorded.'],
            'payment recorded' => ['payment', 'A payment is recorded.'],
            'finalized certificate' => ['document', 'A finalized certificate exists.'],
            'pending cancellation request' => ['cancellation_request', 'The resident asked to cancel. Review that request instead.'],
        ];
    }

    #[DataProvider('blockedOfficeCancels')]
    public function test_office_cancel_is_refused_without_changes(string $case, string $reason): void
    {
        $statusCase = in_array($case, ['pending', 'under_review', 'completed', 'rejected', 'cancelled'], true);
        $r = $this->reservation($statusCase ? $case : 'ready_for_pickup');
        match ($case) {
            'checked_in' => $r->checkinLogs()->create(['verification_result' => CheckinLog::ARRIVAL, 'verified_at' => now(), 'verified_by' => $this->admin->id]),
            'payment' => (new ReservationPayment)->forceFill(['reservation_id' => $r->id, 'amount' => '50.00', 'paid_at' => now(), 'recorded_by' => $this->admin->id])->save(),
            'document' => (new ReservationDocument)->forceFill(['reservation_id' => $r->id, 'template_revision' => str_repeat('a', 64), 'template_filename' => 'master.pdf',
                'stored_path' => 'private/unchanged.pdf', 'original_filename' => 'saved.pdf', 'mime_type' => 'application/pdf', 'file_size' => 20,
                'generated_at' => now(), 'generated_by' => $this->admin->id])->save(),
            'cancellation_request' => $r->cancellationRequests()->create(['open_reservation_id' => $r->id, 'requested_by' => $this->resident->id,
                'reason' => 'No longer needed', 'status' => 'pending', 'requested_at' => now('UTC')]),
            default => null,
        };
        $status = $r->fresh()->status;

        $this->assertSame($reason, app(ReservationFollowups::class)->officeCancelBlock($r->fresh()));
        $page = $this->actingAs($this->admin)->get(route('admin.reservations.show', $r))->assertOk()
            ->assertDontSee(route('admin.reservations.office-cancel.store', $r), false);
        if (in_array($status, [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)) {
            $page->assertSee('Cancel by office: '.$reason);
        }
        $this->officeCancel($r)->assertSessionHasErrors('followup');

        $this->assertSame($status, $r->fresh()->status);
        $this->assertSame(0, $r->statusHistories()->count());
        $this->assertSame(0, $this->resident->notifications()->where('type', 'resident.request_cancelled')->count());
    }

    public function test_office_cancel_requires_reason_confirmation_and_current_status(): void
    {
        $r = $this->reservation('approved');
        $this->officeCancel($r, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->officeCancel($r, ['reason' => 'Too short'])->assertSessionHasErrors('reason');
        $this->officeCancel($r, ['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
        $this->officeCancel($r, ['confirm_office_cancel' => null])->assertSessionHasErrors('confirm_office_cancel');
        $this->officeCancel($r, ['expected_status' => 'ready_for_pickup'])->assertSessionHasErrors('followup');
        $this->assertSame(ReservationStatus::Approved, $r->fresh()->status);
        $this->assertSame(0, $r->statusHistories()->count());
    }

    public function test_only_admins_can_cancel_by_office(): void
    {
        $r = $this->reservation('approved');
        $body = ['reason' => 'A submitted requirement could not be verified.', 'expected_status' => 'approved', 'confirm_office_cancel' => '1'];
        $this->post(route('admin.reservations.office-cancel.store', $r), $body)->assertRedirect(route('login'));
        $this->actingAs($this->resident)->post(route('admin.reservations.office-cancel.store', $r), $body)->assertForbidden();
        $this->assertSame(ReservationStatus::Approved, $r->fresh()->status);
    }

    public function test_admin_page_shows_cancel_by_office_and_residents_do_not(): void
    {
        $r = $this->reservation('approved');
        $this->actingAs($this->admin)->get(route('admin.reservations.show', $r))->assertOk()
            ->assertSee(route('admin.reservations.office-cancel.store', $r), false)
            ->assertSee('Cancels this request, frees the slot and sends the reason to the resident.')
            ->assertSee('data-confirm="Cancel request #'.$r->id.' by office?"', false)
            ->assertSee('name="confirm_office_cancel" value="" data-confirm-value="1"', false);
        $pending = $this->reservation('pending');
        $this->get(route('admin.reservations.show', $pending))->assertOk()
            ->assertSee('data-confirm="Reject request #'.$pending->id.'?"', false);
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $r))->assertOk()
            ->assertDontSee('Cancel by office')->assertDontSee('confirm_office_cancel', false);
    }

    public function test_late_ready_no_show_is_closed_by_office_cancel(): void
    {
        $r = $this->reservation('ready_for_pickup');
        // Marked Ready for Pickup only after the appointment ended, so Mark as missed stays blocked.
        $r->statusHistories()->create(['from_status' => 'approved', 'to_status' => 'ready_for_pickup', 'changed_by' => $this->admin->id, 'changed_at' => now('UTC')]);
        $this->assertSame('It was not ready before the appointment ended.', app(ReservationFollowups::class)->markMissedBlock($r));
        $this->officeCancel($r, ['reason' => 'You did not come for pickup after it was ready.'])->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Cancelled, $r->fresh()->status);
        $this->assertFalse(app(QrTicketVerifier::class)->verify($r->qrTicket->encodedPayload())['valid']);
    }

    public function test_existing_cancellation_wording_is_unchanged(): void
    {
        // Resident cancels a Pending request whose reason happens to match the office note.
        $pending = $this->reservation('pending', $this->schedule('2026-10-30'));
        $this->actingAs($this->resident)->post(route('resident.reservations.cancel', $pending), ['reason' => ReservationFollowups::OFFICE_CANCELLED])->assertSessionHasNoErrors();
        $this->assertSame('Your Clearance request #'.$pending->id.' was cancelled successfully.', $this->resident->notifications()->sole()->data['message']);

        // Approved resident cancellation request whose decision message matches the office note.
        $r = $this->reservation('approved', $this->schedule('2026-10-31'));
        $this->post(route('resident.reservations.cancellation-requests.store', $r), ['reason' => 'No longer needed', 'confirm_request' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.reservations.cancellation-requests.review', [$r, $r->cancellationRequests()->sole()->id]),
            ['decision' => 'approved', 'decision_message' => ReservationFollowups::OFFICE_CANCELLED, 'expected_status' => 'approved', 'confirm_review' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Your Clearance request #'.$r->id.' was cancelled successfully.',
            $this->resident->notifications()->where('type', 'resident.request_cancelled')->where('data->reservation_id', $r->id)->sole()->data['message']);
        $this->assertSame($this->resident->name.' cancelled Clearance request #'.$r->id.'.',
            $this->admin->notifications()->where('type', 'admin.resident_cancelled')->where('data->reservation_id', $r->id)->sole()->data['message']);
    }

    // 3. Past appointment, not reviewed

    public function test_past_not_reviewed_filter_lists_only_pending_and_under_review_with_ended_appointments(): void
    {
        $pending = $this->reservation('pending');
        $review = $this->reservation('under_review');
        $future = $this->reservation('pending', $this->schedule('2026-10-30'), Service::create(['name' => 'Indigency', 'fee_amount' => '0.00', 'is_active' => true]));
        $approved = $this->reservation('approved');
        $ready = $this->reservation('ready_for_pickup');
        // Ends today at 13:00 Manila (ended) and today at 15:00 (not ended).
        $endedToday = $this->reservation('pending', Schedule::create(['date' => '2026-10-28', 'start_time' => '12:00', 'end_time' => '13:00', 'capacity' => 5]));
        $laterToday = $this->reservation('under_review', Schedule::create(['date' => '2026-10-28', 'start_time' => '14:00', 'end_time' => '15:00', 'capacity' => 5]));

        $query = Reservation::query();
        $query->followup('past_not_reviewed');
        $this->assertEqualsCanonicalizing([$pending->id, $review->id, $endedToday->id], $query->pluck('id')->all());

        $this->actingAs($this->admin)->get(route('admin.reservations.index', ['followup' => 'past_not_reviewed']))->assertOk()
            ->assertSee('Past appointment, not reviewed')
            ->assertSee('Request #'.$pending->id.' ', false)->assertSee('Request #'.$review->id.' ', false)
            ->assertDontSee('Request #'.$future->id.' ', false)->assertDontSee('Request #'.$approved->id.' ', false)
            ->assertDontSee('Request #'.$ready->id.' ', false)->assertDontSee('Request #'.$laterToday->id.' ', false);
        $this->assertSame(ReservationStatus::Pending, $pending->fresh()->status);
    }

    // 4. Early visit warning

    public function test_early_visit_warning_shows_only_before_the_appointment_starts(): void
    {
        // This test moves the clock far ahead in one session; idle sign-out is covered by AccountSecurityTest.
        config(['accounts.idle_minutes' => 100000]);
        $r = $this->reservation('ready_for_pickup', $this->schedule('2026-10-30', '09:00'));
        $evidence = fn () => [CheckInReservations::SESSION_KEY => app(CheckInReservations::class)->evidence($r->qrTicket, $this->admin)];
        $this->actingAs($this->admin)->withSession($evidence())->get(route('admin.reservations.show', $r))->assertOk()
            ->assertSee('This is an early visit. The appointment is on October 30, 2026, 9:00 AM. Confirm that the office is accepting this arrival before recording check-in.')
            ->assertSee('Confirm Check-in');

        $this->travelTo(CarbonImmutable::parse('2026-10-30 09:30:00', 'Asia/Manila'));
        $this->withSession($evidence())->get(route('admin.reservations.show', $r))->assertOk()
            ->assertDontSee('This is an early visit.')->assertDontSee('This is a late visit.')->assertSee('Confirm Check-in');
    }

    // 5. A booked session stays on

    public function test_a_session_with_active_bookings_cannot_be_turned_off(): void
    {
        $schedule = $this->schedule('2026-10-30');
        $booked = $this->reservation('approved', $schedule);
        $other = $this->reservation('pending', $schedule, owner: User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]));
        $message = "2 residents are booked. This session can't be turned off. To stop this day for an emergency, use 'Close this day'.";
        $this->assertMatchesRegularExpression('/aria-label="Turn off [^"]*"\s+disabled aria-describedby="slot-lock-'.$schedule->id.'"/',
            $this->actingAs($this->admin)->get(route('admin.schedules.calendar', ['date' => '2026-10-30']))->assertOk()->assertSee($message)->getContent());

        // Forced, also with the old confirmation field.
        foreach ([[], ['confirm_deactivate' => '1']] as $extra) {
            $this->patch(route('admin.schedules.status', $schedule), ['is_active' => '0', ...$extra])->assertSessionHasErrors(['is_active' => $message]);
        }
        $this->assertTrue($schedule->fresh()->is_active);
        $this->assertSame([0, 0], [DB::table('notifications')->count(), DB::table('audit_logs')->where('target_id', $schedule->id)->where('target_type', 'like', '%chedule%')->count()]);

        // One left: singular. None left: it can be turned off.
        $other->forceFill(['status' => ReservationStatus::Cancelled])->save();
        $this->patch(route('admin.schedules.status', $schedule), ['is_active' => '0'])
            ->assertSessionHasErrors(['is_active' => "1 resident is booked. This session can't be turned off. To stop this day for an emergency, use 'Close this day'."]);
        $booked->forceFill(['status' => ReservationStatus::Cancelled])->save();
        $this->patch(route('admin.schedules.status', $schedule), ['is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($schedule->fresh()->is_active);
    }

    public function test_turning_off_a_session_without_active_bookings_works_as_before(): void
    {
        $schedule = $this->schedule('2026-10-30');
        $this->reservation('cancelled', $schedule);
        $this->actingAs($this->admin)->get(route('admin.schedules.calendar', ['date' => '2026-10-30']))->assertOk()->assertSee('Turn off')->assertDontSee('data-slot-lock', false)->assertDontSee(' disabled aria-describedby="slot-lock', false);
        $this->patch(route('admin.schedules.status', $schedule), ['is_active' => '0'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Session turned off. Residents can no longer choose it.');
        $this->assertFalse($schedule->fresh()->is_active);
    }

    // 6. Resident status text

    public function test_ready_for_pickup_resident_text_states_the_pickup_policy(): void
    {
        $r = $this->reservation('ready_for_pickup', $this->schedule('2026-10-30'));
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $r))->assertOk()
            ->assertSee('Your request is ready. Visit the Barangay Calayo hall with your QR ticket to pay any fee and get your certificate. The certificate is printed when you arrive. If you do not come, the request may be cancelled as a missed appointment.');
    }

    // Office cancel reason visible to the resident (prompt 03a-2)

    public function test_office_cancel_reason_is_shown_to_the_owner_only(): void
    {
        $r = $this->reservation('approved', $this->schedule('2026-10-30'));
        $this->officeCancel($r)->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $r))->assertOk()
            ->assertSee('Message from the office:')->assertSee('A submitted requirement could not be verified.');
        $this->get(route('resident.request-status.show', $r))->assertRedirect(route('resident.reservations.show', $r));
        $other = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->actingAs($other)->get(route('resident.reservations.show', $r))->assertNotFound();
        $this->get(route('resident.request-status.show', $r))->assertNotFound();
    }

    public function test_missed_and_resident_cancellations_do_not_show_an_office_message_on_the_request_page(): void
    {
        // Mark as missed.
        $missed = $this->reservation('ready_for_pickup');
        $missed->statusHistories()->create(['from_status' => 'approved', 'to_status' => 'ready_for_pickup', 'changed_by' => $this->admin->id, 'changed_at' => '2026-10-26 01:00:00']);
        $this->actingAs($this->admin)->post(route('admin.reservations.mark-missed.store', $missed), ['expected_status' => 'ready_for_pickup', 'confirm_mark_missed' => '1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $missed))->assertOk()->assertDontSee('Message from the office:');

        // Resident cancels a Pending request.
        $pending = $this->reservation('pending', $this->schedule('2026-10-31'), Service::create(['name' => 'Indigency', 'fee_amount' => '0.00', 'is_active' => true]));
        $this->post(route('resident.reservations.cancel', $pending), ['reason' => 'No longer needed'])->assertSessionHasNoErrors();
        $this->get(route('resident.reservations.show', $pending))->assertOk()->assertDontSee('Message from the office:');

        // Approved resident cancellation request.
        $approved = $this->reservation('approved', $this->schedule('2026-11-01'), Service::create(['name' => 'Residency', 'fee_amount' => '0.00', 'is_active' => true]));
        $this->post(route('resident.reservations.cancellation-requests.store', $approved), ['reason' => 'No longer needed', 'confirm_request' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.reservations.cancellation-requests.review', [$approved, $approved->cancellationRequests()->sole()->id]),
            ['decision' => 'approved', 'decision_message' => 'Approved as requested', 'expected_status' => 'approved', 'confirm_review' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $approved))->assertOk()->assertDontSee('Message from the office:');
    }
}
