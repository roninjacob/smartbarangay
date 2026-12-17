<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\QrTicketIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 06D: resident wizard, My Requests, request details, QR tickets and navigation. */
class ResidentRequestsRedesignTest extends TestCase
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
        $this->travelTo(CarbonImmutable::parse('2026-10-28 14:00:00', 'Asia/Manila'));
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    // Wizard

    public function test_wizard_has_one_four_step_header_and_navigating_back_keeps_the_draft(): void
    {
        $schedule = $this->schedule('2026-11-03');
        $this->actingAs($this->resident)->get(route('resident.reservations.create'))->assertOk()
            ->assertSee('Step 1 of 4')->assertSeeInOrder(['Service', 'Requirements', 'Schedule', 'Review'])
            ->assertSee('Which document do you need?')->assertSee('Free')->assertSee('What you need:');
        $this->post(route('resident.reservations.service'), ['service_id' => $this->service->id])->assertRedirect(route('resident.reservations.requirements'));
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])
            ->assertRedirect(route('resident.reservations.schedule'));

        $step3 = $this->get(route('resident.reservations.schedule', ['date' => '2026-11-03']))->assertOk()->assertSee('Step 3 of 4');
        $header = $this->wizardHeader($step3->getContent());
        // Finished steps link back; the current step is marked; later steps are not links.
        $this->assertStringContainsString('href="'.route('resident.reservations.create').'"', $header);
        $this->assertStringContainsString('href="'.route('resident.reservations.requirements').'"', $header);
        $this->assertStringNotContainsString('href="'.route('resident.reservations.confirm').'"', $header);
        $this->assertSame(1, substr_count($header, 'aria-current="step"'));

        // Going back to earlier steps does not lose the draft.
        $this->get(route('resident.reservations.create'))->assertOk();
        $this->get(route('resident.reservations.requirements'))->assertOk()->assertSee('Step 2 of 4');
        $this->assertSame($this->service->id, (int) session('reservation_wizard.service_id'));
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $schedule->id])->assertRedirect(route('resident.reservations.confirm'));
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_step_one_shows_search_only_with_many_services_and_the_active_request_reason(): void
    {
        $this->actingAs($this->resident)->get(route('resident.reservations.create'))->assertOk()->assertDontSee('data-service-filter', false);
        foreach (range(1, 5) as $i) {
            Service::create(['name' => 'Extra service '.$i, 'fee_amount' => '50.00', 'is_active' => true]);
        }
        $active = $this->reservation('pending');
        $this->get(route('resident.reservations.create'))->assertOk()->assertSee('data-service-filter', false)
            ->assertSee('₱50.00')->assertSee('You already have')->assertSee(route('resident.reservations.show', $active), false);
    }

    public function test_review_shows_sections_with_edit_links_one_submit_button_and_what_happens_next(): void
    {
        $this->service->serviceRequirements()->create(['name' => 'Valid ID', 'is_required' => true]);
        $schedule = $this->schedule('2026-11-03');
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()]);
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $schedule->id]);

        $html = $this->get(route('resident.reservations.confirm'))->assertOk()->assertSee('Step 4 of 4')
            ->assertSeeInOrder(['Service', 'Appointment', 'Your information and answers', 'Files', 'What happens next'])
            ->assertSee('Free')->assertSee('Valid ID')->assertSee('name="confirmation_token"', false)->getContent();
        foreach (['resident.reservations.create', 'resident.reservations.schedule', 'resident.reservations.requirements'] as $route) {
            $this->assertMatchesRegularExpression('#<a class="rr-edit" href="'.preg_quote(route($route), '#').'"#', $html, $route);
        }
        $this->assertSame(1, substr_count($html, 'Submit request</button>'));
        $this->assertSame(1, substr_count($html, 'type="file"'));
    }

    // My Requests

    public function test_my_requests_lists_active_requests_first_and_filters_by_chip(): void
    {
        $completed = $this->reservation('completed', service: $this->newService('Completed service'));
        $this->reservation('pending', service: $this->newService('Pending service'));
        $this->reservation('rejected', service: $this->newService('Rejected service'));
        $this->reservation('cancelled', service: $this->newService('Cancelled service'));
        // The newest record is a past one; active requests still come first.
        $completed->forceFill(['created_at' => now()->addHour()])->save();

        $this->actingAs($this->resident)->get(route('resident.reservations.index'))->assertOk()
            ->assertSeeInOrder(['Active requests', 'Pending service', 'Past requests', 'Completed service'])
            ->assertSee('data-request-chip="active"', false)->assertSee('data-request-chip="completed"', false)->assertSee('data-request-chip="closed"', false);
        $this->get(route('resident.reservations.index', ['view' => 'active']))->assertOk()
            ->assertSee('Pending service')->assertDontSee('Completed service')->assertDontSee('Rejected service');
        $this->get(route('resident.reservations.index', ['view' => 'completed']))->assertOk()
            ->assertSee('Completed service')->assertDontSee('Pending service')->assertDontSee('Cancelled service');
        $this->get(route('resident.reservations.index', ['view' => 'closed']))->assertOk()
            ->assertSee('Rejected service')->assertSee('Cancelled service')->assertDontSee('Pending service')->assertDontSee('Completed service');
        $this->get(route('resident.reservations.index', ['view' => 'not-a-view']))->assertSessionHasErrors('view');
    }

    public function test_my_requests_empty_state_offers_a_new_request(): void
    {
        $this->actingAs($this->resident)->get(route('resident.reservations.index'))->assertOk()
            ->assertSee('No requests yet')->assertSee('href="'.route('resident.reservations.create').'"', false);
    }

    // Redirects and authorization

    public function test_old_request_status_urls_redirect_only_for_the_owner(): void
    {
        $own = $this->reservation('pending');
        $foreign = $this->reservation('pending', owner: User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]));
        $this->get(route('resident.request-status.index'))->assertRedirect(route('login'));
        $this->actingAs($this->admin)->get(route('resident.request-status.show', $own))->assertForbidden();
        $this->actingAs($this->resident)->get(route('resident.request-status.index'))->assertRedirect(route('resident.reservations.index'));
        $this->get(route('resident.request-status.show', $own))->assertRedirect(route('resident.reservations.show', $own));
        $this->get(route('resident.request-status.show', $foreign))->assertNotFound();
        $this->get(route('resident.reservations.show', $foreign))->assertNotFound();
    }

    // Details

    public static function nextActions(): array
    {
        return [
            'pending' => ['pending', 'Cancel request', '#cancel-request'],
            'under review' => ['under_review', null, null],
            'approved' => ['approved', 'Show QR ticket', 'qr'],
            'ready for pickup' => ['ready_for_pickup', 'Show QR ticket', 'qr'],
            'rejected' => ['rejected', 'Start a new request', 'create'],
            'cancelled' => ['cancelled', 'Book again', 'book-again'],
        ];
    }

    #[DataProvider('nextActions')]
    public function test_details_header_has_one_next_action_for_the_status(string $status, ?string $label, ?string $target): void
    {
        $reservation = $this->reservation($status);
        $html = $this->actingAs($this->resident)->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee('Status timeline')->assertSee('Appointment')->assertSee('Fee and payment')->getContent();
        if ($label === null) {
            $this->assertStringNotContainsString('data-next-action', $html);

            return;
        }
        $this->assertSame(1, substr_count($html, 'data-next-action'));
        $href = match ($target) {
            'qr' => route('resident.qr-tickets.show', $reservation->qrTicket),
            'create' => route('resident.reservations.create'),
            'book-again' => route('resident.reservations.book-again', $reservation),
            default => $target,
        };
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote($href, '#').'"[^>]*data-next-action>.*?'.preg_quote($label, '#').'</a>#s', $html);
    }

    public function test_completed_request_with_a_ticket_offers_the_historical_ticket(): void
    {
        $reservation = $this->reservation('ready_for_pickup');
        $reservation->forceFill(['status' => 'completed'])->save();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee('View historical QR ticket')->assertSee(route('resident.qr-tickets.show', $reservation->qrTicket), false);
    }

    public function test_timeline_keeps_the_resident_messages_for_rejection_office_cancel_and_missed(): void
    {
        $rejected = $this->reservation('pending');
        $this->actingAs($this->admin)->patch(route('admin.reservations.status', $rejected), [
            'expected_status' => 'pending', 'status' => 'rejected', 'notes' => 'PRIVATE NOTE', 'resident_message' => 'The ID photo is blurry.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $rejected))->assertOk()
            ->assertSee('Message from the office: The ID photo is blurry.')->assertDontSee('PRIVATE NOTE');

        $officeCancelled = $this->reservation('approved', $this->schedule('2026-10-30'));
        $this->actingAs($this->admin)->post(route('admin.reservations.office-cancel.store', $officeCancelled),
            ['reason' => 'The office is closed for repairs.', 'expected_status' => 'approved', 'confirm_office_cancel' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $officeCancelled))->assertOk()
            ->assertSee('Message from the office: The office is closed for repairs.')->assertSee('Book again');

        $missed = $this->reservation('ready_for_pickup');
        $missed->statusHistories()->create(['from_status' => 'approved', 'to_status' => 'ready_for_pickup', 'changed_by' => $this->admin->id, 'changed_at' => '2026-10-26 01:00:00']);
        $this->actingAs($this->admin)->post(route('admin.reservations.mark-missed.store', $missed), ['expected_status' => 'ready_for_pickup', 'confirm_mark_missed' => '1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->get(route('resident.reservations.show', $missed))->assertOk()
            ->assertSee('Note from the office:')->assertDontSee('Message from the office:');
    }

    public function test_cancellation_uses_the_shared_confirm_dialog_with_the_same_fields(): void
    {
        $reservation = $this->reservation('pending');
        $html = $this->actingAs($this->resident)->get(route('resident.reservations.show', $reservation))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<form method="POST" action="'.preg_quote(route('resident.reservations.cancel', $reservation), '#').'"(.*?)</form>#s', $html, $form));
        foreach (['data-confirm="Cancel this request?"', 'data-confirm-action="Cancel request"', 'name="_token"', 'name="reason"', 'required', 'maxlength="2000"'] as $part) {
            $this->assertStringContainsString($part, $form[0], $part);
        }
        $this->assertStringNotContainsString('data-bs-toggle="modal"', $html);
        $this->assertStringContainsString('id="cancel-request"', $html);

        $this->post(route('resident.reservations.cancel', $reservation), ['reason' => 'No longer needed.'])
            ->assertRedirect(route('resident.reservations.show', $reservation))->assertSessionHas('status');
        $this->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee('Your cancellation reason: No longer needed.')->assertDontSee('id="cancel-request"', false);
    }

    // QR tickets

    public function test_qr_ticket_page_renders_only_for_the_owner(): void
    {
        $reservation = $this->reservation('ready_for_pickup');
        $ticket = $reservation->qrTicket;
        $this->actingAs($this->resident)->get(route('resident.qr-tickets.index'))->assertOk()
            ->assertSee('Request #'.$reservation->id)->assertSee(route('resident.qr-tickets.show', $ticket), false);
        $this->get(route('resident.qr-tickets.show', $ticket))->assertOk()
            ->assertSee(route('resident.qr-tickets.image', $ticket), false)->assertSee('Bring a valid ID')
            ->assertSee('View request details')->assertDontSee($ticket->ticket_code, false);
        $this->assertNull($ticket->fresh()->used_at);

        $other = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->actingAs($other)->get(route('resident.qr-tickets.show', $ticket))->assertNotFound();
        $this->get(route('resident.qr-tickets.image', $ticket))->assertNotFound();
        $this->get(route('resident.qr-tickets.index'))->assertOk()->assertSee('No QR tickets yet');
        $this->actingAs($this->admin)->get(route('resident.qr-tickets.show', $ticket))->assertForbidden();
    }

    // Navigation

    public function test_page_titles_match_the_navigation_labels(): void
    {
        $this->actingAs($this->resident);
        foreach (config('navigation.resident') as $items) {
            foreach ($items as $item) {
                $this->get(route($item['route']))->assertOk()->assertSee('<title>'.$item['label'].' · Barangay Calayo</title>', false);
            }
        }
        $html = $this->get(route('resident.home'))->getContent();
        $this->assertSame(1, preg_match('#<nav class="resident-mobile-nav".*?</nav>#s', $html, $bottom));
        foreach (['resident.home', 'resident.reservations.index', 'resident.qr-tickets.index'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $bottom[0]);
        }
        $this->assertStringContainsString('<span>Account</span>', $bottom[0]);
        $this->assertStringContainsString(route('resident.profile.edit'), $bottom[0]);
    }

    private function wizardHeader(string $html): string
    {
        $this->assertSame(1, preg_match('#<nav class="rr-wiz".*?</nav>#s', $html, $header));

        return $header[0];
    }

    private function schedule(string $date, string $start = '09:00'): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => sprintf('%02d:00:00', (int) $start + 1), 'capacity' => 5, 'is_active' => true]);
    }

    private function newService(string $name): Service
    {
        return Service::create(['name' => $name, 'fee_amount' => '0.00', 'is_active' => true]);
    }

    /** A reservation with an appointment snapshot; Approved and Ready for Pickup get a QR ticket. */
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
}
