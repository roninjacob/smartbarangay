<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\CheckinLog;
use App\Models\OfficeHour;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\AccountNotifications;
use App\Services\CanonicalDocumentPreview;
use App\Services\CertificatePrints;
use App\Services\DocumentTemplateConfiguration;
use App\Services\QrTicketIssuer;
use App\Services\ReservationDocumentInformation;
use App\Support\ServiceFee;
use App\Support\VersionedAsset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CertificatePdf;
use Tests\TestCase;

/** Prompt 06B: the redesigned Admin dashboard, request list, request details, schedules and residents pages. */
class AdminDailyWorkTest extends TestCase
{
    private User $admin;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        Storage::fake('local');
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-07 01:00:00', 'UTC')); // Monday 9:00 AM in Manila.
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Liza Admin', 'first_name' => 'Liza']);
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Juan Dela Cruz']);
        foreach ([OfficeHour::MORNING => ['08:00:00', '12:00:00'], OfficeHour::AFTERNOON => ['13:00:00', '17:00:00']] as $session => [$start, $end]) {
            (new OfficeHour)->forceFill(['weekday' => 1, 'session' => $session, 'start_time' => $start, 'end_time' => $end, 'capacity' => 20])->save();
        }
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function reservation(ReservationStatus $status, string $service = 'Barangay Clearance', string $date = '2026-12-07', string $start = '08:00', string $end = '12:00', string $fee = '50.00'): Reservation
    {
        $schedule = Schedule::whereDate('date', $date)->where('start_time', $start.':00')->where('end_time', $end.':00')->first()
            ?? Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => $end.':00', 'capacity' => 20]);
        $model = Service::firstOrCreate(['name' => $service], ['fee_amount' => $fee]);
        $reservation = $this->resident->reservations()->make(['service_id' => $model->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => $fee, 'appointment_date' => $date, 'appointment_start_time' => $start.':00', 'appointment_end_time' => $end.':00'])->save();

        return $reservation;
    }

    private function arrive(Reservation $reservation): void
    {
        $reservation->checkinLogs()->create(['verification_result' => CheckinLog::ARRIVAL, 'verified_at' => now('UTC'), 'verified_by' => $this->admin->id]);
    }

    private function pay(Reservation $reservation, ?string $amount = null): void
    {
        (new ReservationPayment)->forceFill(['reservation_id' => $reservation->id, 'amount' => $amount ?? $reservation->fee_snapshot,
            'paid_at' => now('UTC'), 'recorded_by' => $this->admin->id])->save();
    }

    /** A Ready for Pickup request whose service has a configured certificate, so every pickup step can be reached. */
    private function certificateRequest(): Reservation
    {
        $service = Service::create(['fee_amount' => '50.00', 'name' => 'Certificate of Residency']);
        $bytes = CertificatePdf::twoPages();
        $path = 'service-document-templates/'.$service->id.'/'.str_repeat('a', 40).'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $master = $service->documentTemplate()->create(['original_filename' => 'A.pdf', 'stored_path' => $path,
            'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'uploaded_at' => now()]);
        app(DocumentTemplateConfiguration::class)->create($service, ['pdf_id' => $master->id,
            'pdf_revision' => $master->revision(), 'is_active' => true], $this->admin->id);
        $template = $service->dynamicDocumentTemplate()->first();
        $field = $template->fields()->create(['field_name' => 'resident_name', 'source' => 'system',
            'label' => 'Resident Name', 'field_type' => 'text', 'is_required' => true]);
        $field->positions()->create(['page_number' => 1, 'x_position' => 40, 'y_position' => 90,
            'width' => 230, 'height' => 30, 'font_size' => 12, 'alignment' => 'left', 'text_behavior' => 'wrap']);
        $reservation = $this->reservation(ReservationStatus::ReadyForPickup, 'Certificate of Residency');
        app(ReservationDocumentInformation::class)->store($reservation, $template->load('fields'), [], app(ReservationDocumentInformation::class)->profile($this->resident));
        app(QrTicketIssuer::class)->issue($reservation);

        return $reservation->fresh();
    }

    private function details(Reservation $reservation): string
    {
        return $this->actingAs($this->admin)->get(route('admin.reservations.show', $reservation))->assertOk()->getContent();
    }

    /** @return array{0: int, 1: ?string, 2: ?string} number of main actions, its label and its href */
    private function mainAction(string $html): array
    {
        preg_match_all('/<a class="btn btn-primary" href="([^"]*)" data-main-action>([^<]*)<\/a>/', $html, $matches);

        return [substr_count($html, 'data-main-action'), $matches[2][0] ?? null, $matches[1][0] ?? null];
    }

    private function queries(callable $request): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $request();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    // 1. Dashboard

    public function test_dashboard_shows_greeting_every_attention_item_stats_and_todays_appointments(): void
    {
        $pending = $this->reservation(ReservationStatus::Pending);
        $ready = $this->reservation(ReservationStatus::ReadyForPickup, 'Indigency', '2026-12-07', '13:00', '17:00');
        $this->arrive($ready);
        $this->reservation(ReservationStatus::Cancelled, 'Cancelled today');
        $this->reservation(ReservationStatus::Approved, 'Next week', '2026-12-14');

        $response = $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()
            ->assertSee('Good morning, Liza')->assertSee('Monday, December 7, 2026')->assertSee('Office open 8:00 AM – 5:00 PM')
            ->assertSee('Scan QR ticket')->assertSee('Review requests');
        foreach ($response->viewData('attention') as $item) {
            $response->assertSee('data-attention-item="'.$item->key.'"', false)->assertSee($item->label);
        }
        $this->assertNotEmpty($response->viewData('attention'));
        $response->assertSeeInOrder(['Requests this month', 'Waiting for review', 'Ready for pickup', 'Collected this month'])
            ->assertSee('1 Pending · 0 Under Review')->assertSee('data-count="4"', false)
            ->assertSee("Today's appointments")->assertSee('2 residents booked · Monday, December 7')
            ->assertSeeInOrder(['Morning', '1 of 20 places booked', 'Juan Dela Cruz', 'Barangay Clearance · #'.$pending->id, 'Needs review first',
                'Afternoon', '1 of 20 places booked', 'Indigency · #'.$ready->id, 'Checked in 9:00 AM'])
            ->assertDontSee('Cancelled today')->assertDontSee('Next week')
            ->assertSee('Scan a QR ticket')->assertSee('1 waiting')->assertSee(route('admin.schedules.calendar'), false);
    }

    public function test_dashboard_without_sessions_today_says_so(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()
            ->assertSee('No office sessions today')->assertSee('No appointments today')->assertSee('Needs your attention');
    }

    // 2. Requests list

    public function test_request_list_filters_by_status_service_date_and_search_and_renders_table_with_phone_cards(): void
    {
        $clearance = $this->reservation(ReservationStatus::Pending, 'Barangay Clearance');
        $indigency = $this->reservation(ReservationStatus::Approved, 'Indigency', '2026-12-08');
        $this->actingAs($this->admin);

        $page = $this->get(route('admin.reservations.index'))->assertOk()
            ->assertSee('class="table dashboard-table align-middle mb-0 rv-worklist-table"', false)
            ->assertSee('data-label="Service"', false)->assertSee('data-label="Appointment"', false)->assertSee('data-status-tabs', false)
            ->assertSee('Morning, 8:00 AM – 12:00 PM');
        $this->assertSame(2, substr_count($page->getContent(), 'data-request-row'));
        $page->assertSeeInOrder(['data-status-tab="all"', '2', 'data-status-tab="pending"', '1'], false);

        $row = fn (Reservation $r) => 'Request #'.$r->id.' ';
        $this->get(route('admin.reservations.index', ['status' => 'pending']))->assertOk()
            ->assertSee($row($clearance), false)->assertDontSee($row($indigency), false);
        $this->assertMatchesRegularExpression('/aria-current="page"\s+data-status-tab="pending"/', $this->get(route('admin.reservations.index', ['status' => 'pending']))->getContent());
        $this->get(route('admin.reservations.index', ['service' => $indigency->service_id]))->assertOk()
            ->assertSee($row($indigency), false)->assertDontSee($row($clearance), false);
        $this->get(route('admin.reservations.index', ['date' => '2026-12-08']))->assertOk()
            ->assertSee($row($indigency), false)->assertDontSee($row($clearance), false);
        $this->get(route('admin.reservations.index', ['search' => 'Clearance']))->assertOk()
            ->assertSee($row($clearance), false)->assertDontSee($row($indigency), false);
        $this->get(route('admin.reservations.index', ['followup' => 'awaiting_review']))->assertOk()
            ->assertSee($row($clearance), false)->assertDontSee($row($indigency), false);
        // Status tabs keep the other filters.
        $this->get(route('admin.reservations.index', ['search' => 'Clearance']))->assertSee('search=Clearance&amp;status=pending', false);

        $this->get(route('admin.reservations.index', ['service' => 'x']))->assertRedirect(route('admin.reservations.index'))->assertSessionHasErrors('service');
        $this->get(route('admin.reservations.index', ['date' => '12/08/2026']))->assertRedirect(route('admin.reservations.index'))->assertSessionHasErrors('date');
        $this->get(route('admin.reservations.index', ['service' => 999]))->assertSessionHasErrors('service');
    }

    // 3. Request details

    public static function closedAndEarlyStatuses(): array
    {
        return [
            'pending' => [ReservationStatus::Pending, 'Start review', true, false],
            'under review' => [ReservationStatus::UnderReview, 'Approve request', true, false],
            'approved' => [ReservationStatus::Approved, 'Mark Ready for Pickup', false, true],
            'completed' => [ReservationStatus::Completed, null, false, false],
            'rejected' => [ReservationStatus::Rejected, null, false, false],
            'cancelled' => [ReservationStatus::Cancelled, null, false, false],
        ];
    }

    #[DataProvider('closedAndEarlyStatuses')]
    public function test_details_show_one_main_action_per_status_and_the_more_actions_area(ReservationStatus $status, ?string $label, bool $reject, bool $officeCancel): void
    {
        $html = $this->details($this->reservation($status, date: '2026-12-10'));
        [$count, $mainLabel] = $this->mainAction($html);
        $this->assertSame($label === null ? 0 : 1, $count);
        $this->assertSame($label, $mainLabel);
        $this->assertSame($reject, str_contains($html, 'data-more-action="reject"'));
        $this->assertSame($officeCancel, str_contains($html, 'data-more-action="office-cancel"'));
        $this->assertSame($reject || $officeCancel, str_contains($html, 'data-more-actions'));
        // Reject lives only in "More actions": the processing form never offers it.
        $this->assertStringNotContainsString('<option value="rejected"', $html);
    }

    public function test_reject_form_in_more_actions_still_requires_the_explanation_and_note(): void
    {
        $reservation = $this->reservation(ReservationStatus::UnderReview, date: '2026-12-10');
        $html = $this->details($reservation);
        $this->assertStringContainsString('name="status" value="rejected"', $html);
        $this->assertStringContainsString('Resident explanation for rejection', $html);
        $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'under_review', 'status' => 'rejected'])
            ->assertSessionHasErrors(['resident_message', 'notes']);
        $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'under_review', 'status' => 'rejected',
            'resident_message' => 'Please bring a valid ID.', 'notes' => 'Missing ID.'])->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Rejected, $reservation->fresh()->status);
    }

    public function test_pickup_steps_move_the_one_main_action_from_check_in_to_completion(): void
    {
        $reservation = $this->certificateRequest();
        $fee = ServiceFee::format('50.00');

        $html = $this->details($reservation);
        $this->assertSame([1, 'Scan QR &amp; check in', '#checkin-heading'], $this->mainAction($html));
        // 08D-4A: printing no longer waits for the check-in, so the checklist says so.
        $this->assertStringContainsString('Step 1 of 4. You can print before or after check-in.', $html);
        $this->assertStringContainsString('data-more-action="office-cancel"', $html);

        $this->arrive($reservation);
        $this->assertSame([1, 'Record payment '.$fee, '#payment-heading'], $this->mainAction($this->details($reservation)));

        $this->post(route('admin.reservations.payment.store', $reservation), ['confirm_payment' => 1])->assertSessionHasNoErrors();
        [$count, $label, $href] = $this->mainAction($this->details($reservation));
        // 08D-4A: the main action opens the Certificate card, where "Print now" and the preview are.
        $this->assertSame([1, 'Print certificate', '#certificate-heading'], [$count, $label, $href]);

        $preview = app(CanonicalDocumentPreview::class);
        $artifact = $preview->create($reservation->fresh(), $this->admin);
        $preview->reviewed($reservation->fresh(), $this->admin, $artifact['token']);
        $this->post(route('admin.reservations.generated.store', $reservation), ['preview_token' => $artifact['token']])->assertSessionHasNoErrors();
        // 08D-4A: a prepared certificate must still be printed before the main action is the release.
        $this->assertSame([1, 'Print certificate', '#certificate-heading'], $this->mainAction($this->details($reservation)));
        app(CertificatePrints::class)->printOne($reservation->fresh(), $this->admin);
        $html = $this->details($reservation);
        $this->assertSame([1, 'Mark as Completed', '#next-status'], $this->mainAction($html));
        $this->assertStringContainsString('Step 4 of 4.', $html);

        $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->mainAction($this->details($reservation))[0]);
    }

    public function test_locked_pickup_steps_leave_no_main_action(): void
    {
        $reservation = $this->reservation(ReservationStatus::ReadyForPickup, fee: '50.00');
        $this->arrive($reservation);
        // A payment that does not match the saved fee is an integrity issue: payment, print and completion stay locked.
        $this->pay($reservation, '10.00');
        $html = $this->details($reservation);
        $this->assertSame(0, $this->mainAction($html)[0]);
        foreach ([2, 3, 4] as $step) {
            $this->assertStringContainsString('data-step="'.$step.'" data-state="locked"', $html);
        }
    }

    // 4. Schedules and residents

    public static function adminPages(): array
    {
        return [
            'calendar' => ['admin.schedules.calendar', [], 'data-admin-calendar'],
            'residents' => ['admin.users.index', [], 'Barangay Calayo residents'],
        ];
    }

    #[DataProvider('adminPages')]
    public function test_schedule_and_resident_pages_render_for_admin_and_are_forbidden_for_residents(string $route, array $params, string $marker): void
    {
        $this->actingAs($this->admin)->get(route($route, $params))->assertOk()->assertSee($marker, false);
        $this->actingAs($this->resident)->get(route($route, $params))->assertForbidden();
    }

    public function test_resident_detail_shows_profile_header_requests_notices_and_separated_access_area(): void
    {
        $reservation = $this->reservation(ReservationStatus::Pending);
        DB::transaction(fn () => app(AccountNotifications::class)->contactUpdated($this->resident));

        $this->actingAs($this->admin)->get(route('admin.users.show', $this->resident))->assertOk()
            ->assertSee('data-resident-header', false)->assertSee('Residency approved')->assertSee('1 request')
            ->assertSee('data-resident-requests', false)->assertSee('Request #'.$reservation->id)
            ->assertSee('data-change-notice', false)->assertSee('Contact Number Updated')
            ->assertSee('data-account-access', false)->assertSee('I confirm this Resident should be deactivated.')
            ->assertSee('Deactivate account');
        $this->actingAs($this->resident)->get(route('admin.users.show', $this->resident))->assertForbidden();
    }

    public function test_resident_list_shows_residency_badges(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()
            ->assertSee('data-residency-badge', false)->assertSee('tone-completed', false)->assertSee('Residency approved');
    }

    // 5. Logo cache-busting

    public function test_logo_and_favicon_urls_carry_a_version(): void
    {
        $version = filemtime(public_path('images/smartbarangay-mark.svg'));
        $url = asset('images/smartbarangay-mark.svg').'?v='.$version;
        $this->get(route('home'))->assertOk()->assertSee('src="'.$url.'"', false)->assertSee('rel="icon" type="image/svg+xml" href="'.$url.'"', false);
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()->assertSee($url, false);
        $this->assertSame(asset('images/missing-logo.svg').'?v=1', VersionedAsset::url('images/missing-logo.svg'));
    }

    // 6. Query budgets

    public function test_dashboard_list_and_details_query_budgets_do_not_grow_with_records(): void
    {
        $seed = function () {
            $this->reservation(ReservationStatus::Pending);
            $this->arrive($this->reservation(ReservationStatus::ReadyForPickup, 'Indigency', '2026-12-07', '13:00', '17:00'));
            $this->reservation(ReservationStatus::Approved, 'Business Clearance', '2026-12-08');
        };
        $seed();
        $detail = $this->reservation(ReservationStatus::ReadyForPickup, 'Detail service');
        $this->actingAs($this->admin);
        $measure = fn () => [
            $this->queries(fn () => $this->get(route('admin.home'))->assertOk()),
            $this->queries(fn () => $this->get(route('admin.reservations.index'))->assertOk()),
            $this->queries(fn () => $this->get(route('admin.reservations.show', $detail))->assertOk()),
        ];
        $small = $measure();
        for ($i = 0; $i < 6; $i++) {
            $seed();
        }
        $this->assertSame($small, $measure());
        [$dashboard, $list, $details] = $small;
        // Every query of the request (session user, navigation badges, attention items, notifications included).
        // Prompt 08B: one more attention count, "Past appointment, not ready" (30 -> 31).
        // Prompt 08D: messages, resubmitted, and requests of rejected and of deactivated residents (31 -> 35).
        // 08D-4A: "Print today" reads the day's requests with what decides a print, a fixed number of queries (35 -> 43).
        // 08D-4B: how many of the waiting requests were corrected by their resident (43 -> 44).
        $this->assertLessThanOrEqual(44, $dashboard);
        // Prompt 08D: the Messages badge and unread messages per listed request (13 -> 15).
        $this->assertLessThanOrEqual(15, $list);
        // Prompt 08B: "Close without release" checks payment, certificate and arrival; the ready time is read once more (32 -> 36).
        // Prompt 08D: the Messages badge and the conversation of this request (36 -> 38).
        // 08D-4B: the replaced files and the voided payments of this request (38 -> 40).
        $this->assertLessThanOrEqual(40, $details);
    }
}
