<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Admin\ReservationController;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\CanonicalDocumentPreview;
use App\Services\DocumentTemplateConfiguration;
use App\Services\GeneratedReservationDocuments;
use App\Services\QrTicketIssuer;
use App\Services\ReservationDocumentInformation;
use App\Services\ReservationPayments;
use App\Services\ReservationTransitions;
use App\Support\PickupWording;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CertificatePdf;
use Tests\TestCase;

/**
 * The office finalizes and prints from Approved or Ready for Pickup; the finalized PDF is admin-only; releasing
 * (Completed) still needs a recorded check-in, the payment and a certificate.
 * These tests used to say "print only after check-in and payment". Residents waited at the hall because of
 * that, so printing no longer waits for either; only release does.
 */
class CertificateCheckInGateTest extends TestCase
{
    private User $admin;

    private User $owner;

    private User $stranger;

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
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function fixture(string $status = 'approved', string $fee = '0.00'): Reservation
    {
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->owner = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Synthetic Owner']);
        $this->stranger = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $service = Service::create(['fee_amount' => $fee, 'name' => 'Synthetic Certificate']);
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
        $hour = 8 + Schedule::count(); // one slot per fixture
        $schedule = Schedule::create(['date' => '2026-12-01', 'start_time' => sprintf('%02d:00', $hour), 'end_time' => sprintf('%02d:00', $hour + 1), 'capacity' => 10]);
        $reservation = $this->owner->reservations()->make(['service_id' => $service->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => $fee])->save();
        app(ReservationDocumentInformation::class)->store($reservation, $template->load('fields'), [], app(ReservationDocumentInformation::class)->profile($this->owner));
        app(QrTicketIssuer::class)->issue($reservation);
        $this->actingAs($this->admin);

        return $reservation->fresh();
    }

    /** Verified scan through the real endpoint: evidence in the admin session, nothing recorded. */
    private function scan(Reservation $reservation): void
    {
        $this->postJson('/admin/qr-verification', ['payload' => $reservation->qrTicket->encodedPayload()])
            ->assertOk()->assertJsonPath('valid', true);
    }

    /** Real check-in: verified scan, then the explicit admin action. */
    private function checkIn(Reservation $reservation): void
    {
        $this->scan($reservation);
        $this->post(route('admin.reservations.check-in.store', $reservation), ['confirm_checkin' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('checkin_logs', ['reservation_id' => $reservation->id, 'verification_result' => 'checked_in']);
    }

    private function finalize(Reservation $reservation)
    {
        $preview = app(CanonicalDocumentPreview::class);
        $artifact = $preview->create($reservation->fresh(), $this->admin);
        $preview->reviewed($reservation->fresh(), $this->admin, $artifact['token']);

        return $this->post(route('admin.reservations.generated.store', $reservation), ['preview_token' => $artifact['token']]);
    }

    /** A historical certificate finalized under the old rule (at Approved). */
    private function historicalDocument(Reservation $reservation): string
    {
        $bytes = CertificatePdf::bytes('Historical certificate '.$reservation->id);
        $path = 'reservation-documents/'.$reservation->id.'/'.str_repeat('h', 40).'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $master = $reservation->service->documentTemplate;
        $reservation->document()->create(['service_document_template_id' => $master->id, 'template_revision' => $master->revision(),
            'template_version' => 1, 'template_filename' => 'A.pdf', 'original_filename' => 'Personalized.pdf',
            'stored_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'content_hash' => hash('sha256', $bytes),
            'generated_by' => $this->admin->id, 'generated_at' => now()]);

        return $bytes;
    }

    // Was "needs Ready for Pickup and a check-in". Printing early is the point now.
    public function test_rule1_finalize_works_from_approved_and_ready_for_pickup_without_a_check_in(): void
    {
        foreach (['approved', 'ready_for_pickup'] as $status) {
            $reservation = $this->fixture($status);
            $show = route('admin.reservations.show', $reservation);
            $this->get($show)->assertOk()->assertSee('Print now')->assertSee('Preview &amp; Finalize Certificate', false)->assertDontSee('data-print-lock', false);
            $this->get(route('admin.reservations.document-preview.show', $reservation))->assertSee('data-finalize-button', false);
            $this->finalize($reservation)->assertRedirect($show)->assertSessionHasNoErrors();
            $this->assertSame($status, $reservation->fresh()->status->value);
            $this->assertNull($reservation->fresh()->document->printed_at, 'Finalizing alone is not a print.');
        }
        $this->assertDatabaseCount('reservation_documents', 2);
        $this->assertDatabaseCount('checkin_logs', 0);

        foreach (['pending', 'under_review', 'completed', 'rejected', 'cancelled'] as $status) {
            $closed = $this->fixture($status);
            $this->assertSame(GeneratedReservationDocuments::STATUS_REQUIRED, app(GeneratedReservationDocuments::class)->finalizeBlock($closed));
            $this->post(route('admin.reservations.document.print-now', $closed))->assertSessionHasErrors('document');
        }
        $this->assertDatabaseCount('reservation_documents', 2);
    }

    // Printing does not wait for the check-in any more; releasing still does.
    public function test_scan_verification_alone_never_releases(): void
    {
        $reservation = $this->fixture('ready_for_pickup');
        $this->historicalDocument($reservation);
        $this->scan($reservation);
        $this->assertDatabaseCount('checkin_logs', 0);
        $this->get(route('admin.reservations.show', $reservation))->assertSee(ReservationController::COMPLETION_CHECKIN_REQUIRED)->assertDontSee('Mark Completed');
        $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed'])
            ->assertSessionHasErrors(['status' => ReservationController::COMPLETION_CHECKIN_REQUIRED]);
        $this->assertSame(ReservationStatus::ReadyForPickup, $reservation->fresh()->status);
        $this->assertDatabaseCount('checkin_logs', 0);
    }

    // Was "print needs a check-in". The print link works in both states; a closed request still refuses it.
    public function test_rule2_and_rule6_print_works_before_check_in_and_stops_when_the_request_is_closed(): void
    {
        $reservation = $this->fixture();
        $bytes = $this->historicalDocument($reservation);
        $entry = route('admin.reservations.document.print', $reservation);
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Preview Generated Document')->assertSee('href="'.$entry.'"', false);
        $this->get(route('admin.services.certificates.index', $reservation->service))->assertOk()->assertSee('href="'.$entry.'"', false);
        foreach (['approved', 'ready_for_pickup'] as $status) {
            $reservation->update(['status' => $status]);
            $url = $this->get($entry)->assertRedirect()->headers->get('Location');
            $this->get($url)->assertOk()->assertSee('Print Certificate');
            $this->assertSame($bytes, $this->get($url.'/pdf')->assertOk()->getContent());
        }

        // Completed: an issued print token stops working, and the entry is refused.
        $reservation->update(['status' => ReservationStatus::Completed]);
        $this->get($url)->assertNotFound();
        $this->get($url.'/pdf')->assertNotFound();
        $this->get($entry)->assertForbidden();

        // The reprint link never prepares a certificate; "Print now" does.
        $bare = $this->fixture('ready_for_pickup');
        $this->get(route('admin.reservations.document.print', $bare))->assertRedirect(route('admin.reservations.show', $bare))
            ->assertSessionHasErrors('document');
    }

    public static function statuses(): array
    {
        return array_map(fn (ReservationStatus $status) => [$status], ReservationStatus::cases());
    }

    #[DataProvider('statuses')]
    public function test_rule3_and_rule4_finalized_pdf_is_admin_only_in_every_status(ReservationStatus $status): void
    {
        $reservation = $this->fixture();
        $bytes = $this->historicalDocument($reservation);
        $reservation->update(['status' => $status]);
        $this->get(route('admin.reservations.generated.show', $reservation))->assertOk();
        $this->assertSame($bytes, $this->get(route('admin.reservations.generated.pdf', $reservation))->assertOk()->getContent());
        $this->get(route('admin.reservations.generated.download', $reservation))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Certificate.pdf"');
        foreach ([$this->owner, $this->stranger] as $resident) {
            $this->actingAs($resident);
            foreach (['show', 'pdf', 'download'] as $action) {
                $this->get(route('resident.reservations.generated.'.$action, $reservation))->assertNotFound()->assertDontSee($bytes, false);
                $this->get(route('admin.reservations.generated.'.$action, $reservation))->assertForbidden();
            }
        }
        $this->actingAs($this->owner)->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertDontSee('generated-document', false)->assertDontSee('Preview Generated Document');
    }

    public function test_resident_preview_is_unchanged_before_finalization_and_points_to_the_office_after(): void
    {
        $reservation = $this->fixture();
        $this->actingAs($this->owner);
        $page = $this->get(route('resident.reservations.document-preview.show', $reservation))->assertOk();
        $artifact = $page->viewData('artifact');
        $this->assertNotNull($artifact);
        $this->get(route('resident.reservations.document-preview.pdf', [$reservation, 'preview' => $artifact['token']]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->stranger)->get(route('resident.reservations.document-preview.show', $reservation))->assertNotFound();

        $this->actingAs($this->admin);
        $this->historicalDocument($reservation);
        $this->actingAs($this->owner);
        $this->get(route('resident.reservations.document-preview.show', $reservation))->assertOk()
            // An Approved request may already be printed, but it is not ready for the resident yet.
            ->assertSee('Your document is being prepared at the barangay office.')
            ->assertViewHas('artifact', null)->assertDontSee('generated-document', false);
        $this->get(route('resident.reservations.document-preview.pdf', [$reservation, 'preview' => $artifact['token']]))->assertStatus(410);
        $reservation->update(['status' => ReservationStatus::ReadyForPickup]);
        $this->get(route('resident.reservations.document-preview.show', $reservation))->assertSee('Your certificate is ready. Collect it at the barangay office.');
        // Admin keeps the existing redirect to the finalized document.
        $this->actingAs($this->admin)->get(route('admin.reservations.document-preview.show', $reservation))
            ->assertRedirect(route('admin.reservations.generated.show', $reservation));
    }

    public function test_rule5_completion_needs_check_in_and_keeps_the_payment_rule(): void
    {
        $reservation = $this->fixture('ready_for_pickup', '50.00');
        $complete = fn () => $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed']);
        // Payment waits for check-in. A payment recorded before that rule stays valid.
        $this->post(route('admin.reservations.payment.store', $reservation), ['confirm_payment' => 1])
            ->assertSessionHasErrors(['payment' => ReservationPayments::CHECKIN_REQUIRED]);
        (new ReservationPayment)->forceFill(['reservation_id' => $reservation->id, 'amount' => '50.00', 'paid_at' => now('UTC'), 'recorded_by' => $this->admin->id])->save();

        // Paid but not checked in: the separate check-in reason.
        $this->get(route('admin.reservations.show', $reservation))->assertSee(ReservationController::COMPLETION_CHECKIN_REQUIRED)
            ->assertSee('href="#checkin-heading"', false)->assertDontSee('Mark Completed');
        $complete()->assertSessionHasErrors(['status' => ReservationController::COMPLETION_CHECKIN_REQUIRED]);
        $this->assertSame(ReservationStatus::ReadyForPickup, $reservation->fresh()->status);
        $this->assertFalse($reservation->qrTicket->fresh()->isUsed());

        // Checked in but unpaid: the existing payment message, not the check-in one.
        $unpaid = $this->fixture('ready_for_pickup', '50.00');
        $this->checkIn($unpaid);
        $response = $this->patch(route('admin.reservations.status', $unpaid), ['expected_status' => 'ready_for_pickup', 'status' => 'completed'])
            ->assertSessionHasErrors('status');
        $this->assertNotSame(ReservationController::COMPLETION_CHECKIN_REQUIRED, session('errors')->first('status'));
        $response->assertRedirect();

        $this->actingAs($this->admin);
        $this->checkIn($reservation);
        // The service produces a certificate, so Completed waits for it.
        $complete()->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
        $this->finalize($reservation)->assertSessionHasNoErrors();
        $complete()->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
        $this->post(route('admin.reservations.document.print-now', $reservation))->assertSessionHasNoErrors();
        $complete()->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);
        $this->assertTrue($reservation->qrTicket->fresh()->isUsed());
    }

    // Print before payment (payment used to come first)

    /** @return array<int, string> step number => state, read from the rendered checklist */
    private function checklist(Reservation $reservation): array
    {
        $html = $this->get(route('admin.reservations.show', $reservation))->assertOk()->getContent();
        preg_match_all('/data-step="(\d)" data-state="(\w+)"/', $html, $matches);

        return array_combine(array_map('intval', $matches[1]), $matches[2]);
    }

    private function pay(Reservation $reservation)
    {
        return $this->post(route('admin.reservations.payment.store', $reservation), ['confirm_payment' => 1]);
    }

    // Was "a paid service prints only after payment". Only the release waits for the payment now.
    public function test_paid_service_prints_before_payment_but_is_released_only_after_it(): void
    {
        $reservation = $this->fixture('ready_for_pickup', '50.00');
        $this->assertNull(app(GeneratedReservationDocuments::class)->finalizeBlock($reservation));
        $this->post(route('admin.reservations.document.print-now', $reservation))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($reservation->fresh()->document->printed_at);
        $this->assertNull($reservation->fresh()->payment);

        $this->checkIn($reservation);
        $complete = fn () => $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed']);
        $complete()->assertSessionHasErrors('status');
        $this->pay($reservation)->assertSessionHasNoErrors();
        $complete()->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);
    }

    // A wrong payment record stops the release. It stops the print only for a resident who must pay first.
    public function test_payment_integrity_issue_blocks_release_and_a_pay_first_print(): void
    {
        $reservation = $this->fixture('ready_for_pickup', '50.00');
        $this->checkIn($reservation);
        (new ReservationPayment)->forceFill(['reservation_id' => $reservation->id, 'amount' => '10.00',
            'paid_at' => now(), 'recorded_by' => $this->admin->id])->save();
        $message = app(ReservationPayments::class)->completionBlockReason($reservation->fresh());
        $this->assertStringContainsString('payment integrity issue', $message);
        $this->assertSame($message, app(ReservationTransitions::class)->releaseBlock($reservation->fresh()));
        $this->assertNull(app(GeneratedReservationDocuments::class)->finalizeBlock($reservation->fresh()));

        $this->owner->forceFill(['pay_first_before_printing' => true])->save();
        $this->assertSame($message, app(GeneratedReservationDocuments::class)->finalizeBlock($reservation->fresh()));
        $this->finalize($reservation)->assertForbidden();
        $this->get(route('admin.reservations.document.print', $reservation))->assertForbidden();
    }

    // Pickup checklist

    public function test_checklist_for_a_paid_service_follows_the_server_rules_step_by_step(): void
    {
        $reservation = $this->fixture('ready_for_pickup', '50.00');
        $show = route('admin.reservations.show', $reservation);
        $complete = fn () => $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed']);

        // Printing is available at any time; payment and release keep their order.
        $this->assertSame([1 => 'next', 2 => 'locked', 3 => 'waiting', 4 => 'locked'], $this->checklist($reservation));
        $this->get($show)->assertSee('2. Record payment (₱50.00 received)')->assertSee('Check in the resident first.')
            ->assertSee('data-step="4" data-state="locked"', false);
        // Locked steps are rejected by the server too.
        $this->pay($reservation)->assertSessionHasErrors('payment');
        $complete()->assertSessionHasErrors('status');

        $this->checkIn($reservation);
        $this->assertSame([1 => 'done', 2 => 'next', 3 => 'waiting', 4 => 'locked'], $this->checklist($reservation));
        $this->get($show)->assertSee('href="#payment-heading"', false)->assertSee('Record the payment first.');
        $complete()->assertSessionHasErrors('status');

        $this->pay($reservation)->assertSessionHasNoErrors();
        // Print is next; completion waits for the certificate.
        $this->assertSame([1 => 'done', 2 => 'done', 3 => 'next', 4 => 'locked'], $this->checklist($reservation));
        $this->get($show)->assertSee('href="'.route('admin.reservations.document-preview.show', $reservation).'"', false)
            ->assertSee(GeneratedReservationDocuments::PRINT_REQUIRED);
        $complete()->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
        $this->finalize($reservation)->assertSessionHasNoErrors();
        // Finalizing does not count as a recorded print.
        $complete()->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
        $this->assertSame([1 => 'done', 2 => 'done', 3 => 'next', 4 => 'locked'], $this->checklist($reservation));
        $this->post(route('admin.reservations.document.print-now', $reservation))->assertSessionHasNoErrors();

        $this->assertSame([1 => 'done', 2 => 'done', 3 => 'done', 4 => 'next'], $this->checklist($reservation));
        $this->get($show)->assertSee('href="'.route('admin.reservations.document.print', $reservation).'"', false)->assertSee('href="#next-status"', false);
        $this->get(route('admin.reservations.document.print', $reservation))->assertRedirect();
        $complete()->assertSessionHasNoErrors();
        $this->get($show)->assertDontSee('data-pickup-checklist', false);
    }

    public function test_checklist_for_a_free_service_skips_payment(): void
    {
        $reservation = $this->fixture('ready_for_pickup', '0.00');
        $this->assertSame([1 => 'next', 2 => 'done', 3 => 'waiting', 4 => 'locked'], $this->checklist($reservation));
        $this->get(route('admin.reservations.show', $reservation))->assertSee('No payment needed.')->assertDontSee('received)');
        $this->checkIn($reservation);
        $this->assertSame([1 => 'done', 2 => 'done', 3 => 'next', 4 => 'locked'], $this->checklist($reservation));
        $this->post(route('admin.reservations.document.print-now', $reservation))->assertSessionHasNoErrors();
        $this->assertSame([1 => 'done', 2 => 'done', 3 => 'done', 4 => 'next'], $this->checklist($reservation));
    }

    public function test_checklist_only_shows_for_ready_for_pickup(): void
    {
        $reservation = $this->fixture('approved');
        $this->get(route('admin.reservations.show', $reservation))->assertOk()->assertDontSee('data-pickup-checklist', false);
    }

    // Resident wording

    public function test_ready_for_pickup_notification_and_qr_ticket_note_use_the_hall_wording(): void
    {
        $reservation = $this->fixture('approved');
        $this->post(route('admin.reservations.document.print-now', $reservation))->assertSessionHasNoErrors();
        $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'approved', 'status' => 'ready_for_pickup', 'confirm_ready' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Your Synthetic Certificate request #'.$reservation->id.' is ready. Come on your appointment day with your QR ticket and a valid ID.',
            $this->owner->notifications()->where('type', 'resident.ready_for_pickup')->sole()->data['message']);
        $this->actingAs($this->owner)->get(route('resident.qr-tickets.show', $reservation->qrTicket))->assertOk()
            ->assertSee('Show this QR at the barangay hall. Keep it private; it is linked to your request.')
            ->assertDontSee('Pickup eligibility is determined by the current reservation status.');
        $this->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee(PickupWording::READY);
    }
}
