<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\GlobalSearch;
use App\Services\QrTicketIssuer;
use App\Services\QrTicketVerifier;
use App\Services\ReservationDocumentInformation;
use App\Services\ReservationFollowups;
use App\Services\ReservationPayments;
use App\Services\ScheduleChangeNotices;
use App\Services\ScheduledNotifications;
use App\Support\PreviewOnlyPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Smalot\PdfParser\Parser;
use Tests\Support\CertificatePdf;
use Tests\Support\RecordsCheckIn;
use Tests\TestCase;

/** Request and pickup flow fixes. */
class PickupFlowFixesTest extends TestCase
{
    use \Tests\Support\ReviewsClosures;
    use RecordsCheckIn;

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
        $this->at('2026-10-28 14:00:00');
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Old Name']);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '50.00', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    private function at(string $manila): void
    {
        $this->travelTo(CarbonImmutable::parse($manila, 'Asia/Manila'));
    }

    private function request(string $status, string $date, string $fee = '50.00', ?string $readyAt = null, string $start = '09:00:00', string $end = '10:00:00'): Reservation
    {
        $slot = Schedule::create(['date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => 1, 'is_active' => true]);
        $reservation = $this->resident->reservations()->make(['service_id' => $this->service->id, 'schedule_id' => $slot->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => $fee, 'appointment_date' => $date, 'appointment_start_time' => $start, 'appointment_end_time' => $end,
            'resident_snapshot' => ['resident_name' => 'Old Name', 'resident_contact' => null]])->save();
        if (in_array($status, ['approved', 'ready_for_pickup'], true)) {
            app(QrTicketIssuer::class)->issue($reservation);
        }
        if ($status === 'ready_for_pickup') {
            $ready = CarbonImmutable::parse($readyAt ?? $date.' 08:00:00', 'Asia/Manila');
            $reservation->statusHistories()->create(['from_status' => 'approved', 'to_status' => 'ready_for_pickup', 'changed_by' => $this->admin->id, 'changed_at' => $ready->utc()]);
        }

        return $reservation->refresh();
    }

    private function remind(string $manila): array
    {
        $this->at($manila);

        return app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
    }

    private function messages(): array
    {
        return $this->resident->notifications()->get()->pluck('data.message')->all();
    }

    private function attention(string $key): int
    {
        return (int) (collect(app(AdminAttention::class)->items(fresh: true))->firstWhere('key', $key)?->count ?? 0);
    }

    private function close(Reservation $reservation, array $input = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.reservations.close-without-release.store', $reservation),
            [...['close_reason' => 'Paid but never came back for it.', 'expected_status' => 'ready_for_pickup', 'confirm_close_without_release' => '1'], ...$input]);
    }

    private function scan(Reservation $reservation): array
    {
        return $this->actingAs($this->admin)->postJson('/admin/qr-verification', ['payload' => $reservation->qrTicket->encodedPayload()])->assertOk()->json();
    }

    // Step 1 ------------------------------------------------------------------------------------------------------

    private function previewable(): Reservation
    {
        foreach (array_keys(BarangaySetting::OFFICIALS) as $key) {
            (new BarangaySetting)->forceFill(['key' => $key, 'value' => 'Maria Reyes Santos'])->save();
        }
        $bytes = CertificatePdf::bytes();
        $path = 'service-document-templates/'.$this->service->id.'/'.str_repeat('a', 40).'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $master = $this->service->documentTemplate()->create(['original_filename' => 'Official.pdf', 'stored_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'uploaded_at' => now()]);
        $template = $this->service->dynamicDocumentTemplate()->make();
        $template->forceFill(['service_document_template_id' => $master->id, 'source_revision' => $master->revision(), 'source_content_hash' => hash('sha256', $bytes), 'source_filename' => 'Official.pdf', 'version' => 1, 'is_active' => true])->save();
        $field = $template->fields()->create(['field_name' => 'resident_name', 'source' => 'system', 'label' => 'Name', 'field_type' => 'text', 'is_required' => false]);
        $field->positions()->create(['page_number' => 1, 'x_position' => 40, 'y_position' => 40, 'width' => 400, 'height' => 30, 'font_size' => 12, 'alignment' => 'left', 'text_behavior' => 'wrap']);
        $reservation = $this->request('pending', '2026-11-05');
        $information = app(ReservationDocumentInformation::class);
        $information->store($reservation, $template->load('fields'), [], $information->profile($this->resident));

        return $reservation->refresh();
    }

    private function previewText(User $user, string $prefix, Reservation $reservation): string
    {
        $artifact = $this->actingAs($user)->get(route($prefix.'.reservations.document-preview.show', $reservation))->assertOk()->viewData('artifact');
        $this->assertNotNull($artifact);
        $pdf = $this->get(route($prefix.'.reservations.document-preview.pdf', [$reservation, 'preview' => $artifact['token']]))->assertOk();

        return (new Parser)->parseContent($pdf->getContent())->getText();
    }

    public function test_resident_preview_is_marked_and_the_admin_preview_is_not(): void
    {
        $reservation = $this->previewable();
        $this->assertStringContainsString('NOT VALID', $this->previewText($this->resident, 'resident', $reservation));
        $this->assertStringNotContainsString('NOT VALID', $this->previewText($this->admin, 'admin', $reservation));
    }

    public function test_the_mark_is_on_every_page_and_keeps_page_sizes(): void
    {
        $source = CertificatePdf::twoPages();
        $before = (new Parser)->parseContent($source)->getPages();
        $after = (new Parser)->parseContent(PreviewOnlyPdf::mark($source))->getPages();
        $this->assertCount(2, $after);
        foreach ($after as $i => $page) {
            $this->assertStringContainsString('NOT VALID', $page->getText());
            $this->assertEqualsWithDelta((float) $before[$i]->getDetails()['MediaBox'][2], (float) $page->getDetails()['MediaBox'][2], 0.5);
        }
    }

    public function test_the_final_certificate_code_never_uses_the_preview_mark(): void
    {
        foreach (['GeneratedReservationDocuments', 'FinalCertificatePdf'] as $class) {
            $file = collect([app_path("Services/$class.php"), app_path("Support/$class.php")])->first(fn ($path) => is_file($path));
            $this->assertNotNull($file, $class);
            $this->assertStringNotContainsString('PreviewOnlyPdf', file_get_contents($file));
        }
    }

    public static function closedOutcomes(): array
    {
        return [['rejected', null], ['cancelled', null], ['cancelled', ReservationFollowups::CLOSED_WITHOUT_RELEASE]];
    }

    #[DataProvider('closedOutcomes')]
    public function test_closed_requests_have_no_resident_preview(string $status, ?string $note): void
    {
        $reservation = $this->previewable();
        $artifact = $this->actingAs($this->resident)->get(route('resident.reservations.document-preview.show', $reservation))->viewData('artifact');
        $reservation->forceFill(['status' => $status])->save();
        $reservation->statusHistories()->create(['from_status' => 'ready_for_pickup', 'to_status' => $status, 'changed_by' => $this->admin->id, 'changed_at' => now('UTC'), 'notes' => $note]);

        $this->get(route('resident.reservations.document-preview.show', $reservation))->assertForbidden()->assertDontSee('<iframe', false);
        $this->get(route('resident.reservations.document-preview.pdf', [$reservation, 'preview' => $artifact['token']]))->assertForbidden();
        $this->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertDontSee(route('resident.reservations.document-preview.show', $reservation));
    }

    // Step 2 ------------------------------------------------------------------------------------------------------

    /** Closing a day cancels its bookings (ClosedDayBookingsTest); a paid one stays, and its resident is told once. */
    public function test_a_paid_request_on_a_closed_day_is_told_once_and_gets_no_reminder(): void
    {
        // This test moves the clock far ahead in one session; idle sign-out is covered by AccountSecurityTest.
        config(['accounts.idle_minutes' => 100000]);
        $reservation = $this->request('ready_for_pickup', '2026-10-30');
        ReservationPayment::unguarded(fn () => $reservation->payment()->create(['amount' => '50.00', 'recorded_by' => $this->admin->id, 'paid_at' => now('UTC')]));
        $this->actingAs($this->admin)->saveReviewedClosure(['type' => 'dates', 'start_date' => '2026-10-30', 'reason' => 'Holiday'])
            ->assertSessionHas('status', 'Closed: Oct 30, 2026. 1 request was not cancelled; see Needs action.');
        $this->assertSame(1, $this->resident->notifications()->where('type', ScheduleChangeNotices::TYPE)->count());

        $this->actingAs($this->resident)->get(route('resident.reservations.show', $reservation))->assertSee('data-schedule-notice', false)
            ->assertSee('The barangay office is closed on October 30, 2026. Your request stays open and the office will contact you.');
        $this->assertSame(0, $this->remind('2026-10-29 18:00:00')['tomorrow']);
        $this->assertCount(1, $this->messages());
        $this->assertStringNotContainsString('tomorrow', $this->messages()[0]);
        $this->actingAs($this->admin)->get(route('admin.activity-log.index'))->assertSee('1 left for the office to handle.');
    }

    /** A booked session can no longer be turned off; one turned off before that rule still tells its resident. */
    public function test_a_booked_session_that_is_already_off_tells_the_resident_once(): void
    {
        $reservation = $this->request('approved', '2026-10-30');
        $reservation->schedule->update(['is_active' => false]);
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $reservation))
            ->assertSee('Your appointment session on October 30, 2026 is no longer available.');
        $this->assertSame(0, $this->remind('2026-10-29 18:00:00')['tomorrow']);
        $this->assertSame(0, $this->remind('2026-10-29 18:30:00')['tomorrow']);
        $this->assertSame(1, $this->resident->notifications()->where('type', ScheduleChangeNotices::TYPE)->count());
    }

    // Step 3 ------------------------------------------------------------------------------------------------------

    public function test_past_appointment_not_ready_is_counted_filtered_and_summarised(): void
    {
        $late = $this->request('approved', '2026-10-27');
        $review = $this->request('under_review', '2026-10-26');
        $this->request('approved', '2026-10-30');
        $this->request('ready_for_pickup', '2026-10-25');
        $this->assertSame(2, $this->attention('past_not_ready'));
        $listed = $this->get(route('admin.reservations.index', ['followup' => 'past_not_ready']))->assertOk()->assertSee('Past appointment, not ready');
        $this->assertEqualsCanonicalizing([$late->id, $review->id], collect($listed->viewData('reservations')->items())->pluck('id')->all());
        app(ScheduledNotifications::class)->adminDailySummary(app(AdminAttention::class), CarbonImmutable::now('Asia/Manila'));
        $this->assertStringContainsString('2 past appointments not ready', $this->admin->notifications()->sole()->data['message']);
    }

    public function test_appointment_reminder_mentions_the_ticket_only_when_ready(): void
    {
        $this->request('approved', '2026-10-30');
        $this->request('ready_for_pickup', '2026-10-30', readyAt: '2026-10-28 10:00:00', start: '13:00:00', end: '14:00:00');
        $this->assertSame(2, $this->remind('2026-10-29 18:00:00')['tomorrow']);
        $waiting = collect($this->messages())->sole(fn ($message) => str_contains($message, 'still being prepared'));
        $this->assertStringNotContainsString('Bring your QR ticket', $waiting);
        $this->assertCount(1, array_filter($this->messages(), fn ($message) => str_contains($message, 'Bring your QR ticket')));
        $this->assertSame(0, $this->remind('2026-10-29 18:30:00')['tomorrow']);
    }

    // Step 4 ------------------------------------------------------------------------------------------------------

    public static function closingPaths(): array
    {
        return [['completed'], ['rejected'], ['missed'], ['closed_without_release']];
    }

    #[DataProvider('closingPaths')]
    public function test_every_closing_path_closes_the_pending_cancellation(string $path): void
    {
        $reservation = $this->request($path === 'rejected' ? 'under_review' : 'ready_for_pickup',
            $path === 'missed' ? '2026-10-27' : '2026-10-30', '0.00', $path === 'missed' ? null : '2026-10-28 08:00:00');
        app(ReservationFollowups::class)->requestCancellation($this->resident, $reservation->id, 'No longer needed');
        $this->assertSame(1, $this->attention('cancellations'));
        $status = $reservation->status->value;
        if (in_array($path, ['completed', 'closed_without_release'], true)) {
            $this->recordCheckIn($reservation, $this->admin->id);
        }
        match ($path) {
            'completed', 'rejected' => $this->patch(route('admin.reservations.status', $reservation), ['status' => $path, 'expected_status' => $status, 'resident_message' => $path === 'rejected' ? 'Incomplete files.' : null, 'notes' => 'x'])->assertSessionHasNoErrors(),
            'missed' => $this->post(route('admin.reservations.mark-missed.store', $reservation), ['expected_status' => $status, 'confirm_mark_missed' => '1'])->assertSessionHasNoErrors(),
            'closed_without_release' => $this->close($reservation)->assertSessionHasNoErrors(),
        };
        $this->assertTrue(in_array($reservation->fresh()->status, [ReservationStatus::Completed, ReservationStatus::Rejected, ReservationStatus::Cancelled], true));
        $this->assertNotSame('pending', $reservation->cancellationRequests()->sole()->status);
        $this->assertSame(0, $this->attention('cancellations'));
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $reservation))->assertOk()->assertDontSee('awaiting office decision');
    }

    public function test_office_cancel_still_needs_the_pending_request_to_be_reviewed(): void
    {
        $reservation = $this->request('approved', '2026-10-30');
        app(ReservationFollowups::class)->requestCancellation($this->resident, $reservation->id, 'No longer needed');
        $this->assertNotNull(app(ReservationFollowups::class)->officeCancelBlock($reservation));
        $this->assertSame(1, $this->attention('cancellations'));
    }

    // Step 5 ------------------------------------------------------------------------------------------------------

    public function test_payment_waits_for_check_in(): void
    {
        $reservation = $this->request('ready_for_pickup', '2026-10-28');
        $url = route('admin.reservations.payment.store', $reservation);
        $this->get(route('admin.reservations.show', $reservation))->assertSee(ReservationPayments::CHECKIN_REQUIRED)->assertDontSee('action="'.$url.'"', false);
        $this->post($url, ['confirm_payment' => 1])->assertSessionHasErrors(['payment' => ReservationPayments::CHECKIN_REQUIRED]);
        $this->assertDatabaseCount('reservation_payments', 0);
        $this->recordCheckIn($reservation, $this->admin->id);
        $this->get(route('admin.reservations.show', $reservation))->assertSee('action="'.$url.'"', false);
        $this->post($url, ['confirm_payment' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservation_payments', 1);
    }

    public function test_close_without_release_frees_the_slot_and_keeps_the_payment(): void
    {
        $reservation = $this->request('ready_for_pickup', '2026-10-28');
        $this->recordCheckIn($reservation, $this->admin->id);
        app(ReservationPayments::class)->record($reservation, $this->admin);
        $payment = ReservationPayment::sole()->getAttributes();
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Close without release')->assertSee('refund');

        $this->close($reservation, ['close_reason' => ''])->assertSessionHasErrors('close_reason');
        $this->close($reservation, ['close_reason' => 'short'])->assertSessionHasErrors('close_reason');
        $this->close($reservation, ['confirm_close_without_release' => null])->assertSessionHasErrors('confirm_close_without_release');
        $this->assertSame(ReservationStatus::ReadyForPickup, $reservation->fresh()->status);

        $this->close($reservation)->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
        $this->assertSame($payment, ReservationPayment::sole()->getAttributes());
        $this->assertFalse(Reservation::occupyingSlot()->whereKey($reservation->id)->exists());
        $this->assertSame('denied', $this->scan($reservation)['outcome']);
        $this->assertStringContainsString('Paid but never came back for it.', implode(' ', $this->messages()));
        $this->get(route('admin.activity-log.index'))->assertSee('Closed without release')->assertSee('Paid but never came back for it.');
        $this->get(route('admin.reports.collections', ['period' => 'month']))->assertOk()->assertSee('50.00')->assertSee('losed without release');
        $csv = $this->get(route('admin.reports.collections.export', ['period' => 'month']))->streamedContent();
        $this->assertStringContainsString('Paid (request closed without release)', $csv);
        $csv = $this->get(route('admin.reports.reservations.export', ['period' => 'month']))->streamedContent();
        $this->assertStringContainsString('Cancelled (closed without release)', $csv);
        $this->assertStringNotContainsString('Completed', $csv);
        // Closing again is refused.
        $this->close($reservation)->assertSessionHasErrors();
    }

    public function test_close_without_release_needs_a_payment_or_check_in_and_an_admin(): void
    {
        $untouched = $this->request('ready_for_pickup', '2026-10-28');
        $this->close($untouched)->assertSessionHasErrors();
        $this->assertSame(ReservationStatus::ReadyForPickup, $untouched->fresh()->status);
        $this->actingAs($this->resident)->post(route('admin.reservations.close-without-release.store', $untouched), [])->assertForbidden();
    }

    // Step 6 ------------------------------------------------------------------------------------------------------

    public function test_uncollected_reminders_go_out_on_day_3_and_day_7_only(): void
    {
        $this->request('ready_for_pickup', '2026-10-20', readyAt: '2026-10-20 08:00:00');
        $sent = [];
        foreach (range(21, 31) as $day) {
            $sent[$day] = $this->remind("2026-10-$day 18:00:00")['uncollected'] + $this->remind("2026-10-$day 18:05:00")['uncollected'];
        }
        $this->assertSame([23 => 1, 27 => 1], array_filter($sent));
    }

    public function test_ready_after_the_appointment_is_not_called_missed(): void
    {
        $late = $this->request('ready_for_pickup', '2026-10-20', readyAt: '2026-10-25 08:00:00');
        $this->assertNotNull(app(ReservationFollowups::class)->markMissedBlock($late));
        $this->assertSame(1, $this->remind('2026-10-28 18:00:00')['uncollected']);
        $this->assertStringNotContainsString('missed', strtolower($this->messages()[0]));
        foreach ([route('resident.reservations.show', $late), route('resident.qr-tickets.show', $late->qrTicket)] as $url) {
            $this->actingAs($this->resident)->get($url)->assertOk()->assertDontSee('cancelled as a missed appointment')->assertSee('during office hours');
        }
    }

    // Step 7 ------------------------------------------------------------------------------------------------------

    public function test_the_submitted_name_is_used_everywhere(): void
    {
        $reservation = $this->request('ready_for_pickup', '2026-10-28');
        $this->recordCheckIn($reservation, $this->admin->id);
        app(ReservationPayments::class)->record($reservation, $this->admin);
        $this->resident->forceFill(['name' => 'New Name', 'first_name' => null, 'last_name' => null])->save();

        foreach (['admin.reservations.index', 'admin.reservations.show'] as $route) {
            $this->get(route($route, $route === 'admin.reservations.show' ? $reservation : []))->assertSee('Old Name')->assertSee('Now: New Name');
        }
        foreach (['reservations', 'collections', 'checkins'] as $report) {
            $this->get(route('admin.reports.'.$report, ['period' => 'month']))->assertOk()->assertSee('Old Name')->assertDontSee('New Name');
            $csv = $this->get(route("admin.reports.$report.export", ['period' => 'month']))->streamedContent();
            $this->assertStringContainsString('Old Name', $csv, $report);
            $this->assertStringNotContainsString('New Name', $csv, $report);
        }
        $this->get(route('admin.schedules.calendar', ['date' => '2026-10-28']))->assertOk()->assertDontSee('New Name');
        $result = $this->scan($reservation);
        $this->assertSame(['Old Name', 'New Name'], [$result['reservation']['resident'], $result['reservation']['resident_now']]);
        foreach (['old name', 'NEW NAME'] as $term) {
            $this->assertSame([$reservation->id], app(GlobalSearch::class)->requests($term)->get()->modelKeys(), $term);
            $this->assertCount(1, $this->get(route('admin.reservations.index', ['search' => $term]))->viewData('reservations')->items());
        }
    }

    // Step 8 ------------------------------------------------------------------------------------------------------

    public function test_scan_result_shows_the_photo_only_through_the_admin_route(): void
    {
        $reservation = $this->request('ready_for_pickup', '2026-10-28');
        $this->assertArrayNotHasKey('photo_url', $this->scan($reservation)['reservation']);
        $path = 'profile-pictures/'.$this->resident->id.'/'.str_repeat('a', 40).'.jpg';
        Storage::disk('local')->put($path, 'image');
        $this->resident->forceFill(['profile_picture' => $path])->save();
        $url = $this->scan($reservation)['reservation']['photo_url'];
        $this->assertSame(route('admin.users.picture', $this->resident), $url);
        $this->actingAs($this->resident)->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect();
        $this->actingAs($this->admin)->get(route('admin.qr-verification.index'))->assertSee('Check a valid ID before releasing.');
    }

    public function test_deactivated_account_keeps_the_denied_outcome_with_an_admin_reason(): void
    {
        $reservation = $this->request('ready_for_pickup', '2026-10-28');
        $this->resident->forceFill(['is_active' => false])->save();
        $result = $this->scan($reservation);
        $this->assertSame([false, QrTicketVerifier::DENIED, 'account_deactivated'], [$result['valid'], $result['outcome'], $result['reason']]);
        $this->assertStringContainsString('Account deactivated — confirm with the office', $result['message']);
        $this->assertArrayNotHasKey('reservation', $result);
        $this->get(route('admin.reservations.show', $reservation))->assertSee('data-resident-deactivated', false);

        $unknown = $this->postJson('/admin/qr-verification', ['payload' => 'SBQ1:'.fake()->uuid()])->json();
        $this->assertSame('denied', $unknown['outcome']);
        $this->assertNotSame('account_deactivated', $unknown['reason']);
    }

    // Step 9 ------------------------------------------------------------------------------------------------------

    public function test_active_ticket_can_be_printed_and_a_closed_one_cannot(): void
    {
        $reservation = $this->request('ready_for_pickup', '2026-10-28');
        $url = route('resident.qr-tickets.show', $reservation->qrTicket);
        $this->actingAs($this->resident)->get($url)->assertOk()->assertSee('data-ticket-print', false)->assertSee('Bring a valid ID.')
            ->assertSee('Barangay Calayo hall, Nasugbu, Batangas')->assertSee('Request #'.$reservation->id);
        $reservation->forceFill(['status' => 'cancelled'])->save();
        $this->get($url)->assertDontSee('data-ticket-print', false);
        $css = file_get_contents(resource_path('css/resident.css'));
        $this->assertStringContainsString('@page ticket', $css);
    }
}
