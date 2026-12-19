<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\PickupResponse;
use App\Enums\ReservationStatus;
use App\Mail\BrandedEmail;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\ReservationPayment;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\CertificateCorrections;
use App\Services\CertificatePrints;
use App\Services\GeneratedReservationDocuments;
use App\Services\PickupPlans;
use App\Services\ReservationFollowups;
use App\Services\ReservationNotifications;
use App\Services\ReservationPayments;
use App\Services\ScheduledNotifications;
use App\Support\ActivityEvents;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Tests\Support\PrintableRequests;
use Tests\TestCase;

/** Mistakes are corrected in a recorded way; nothing is deleted or undone silently. */
class FixMistakesTest extends TestCase
{
    use PrintableRequests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPrintableRequests();
    }

    protected function tearDown(): void
    {
        $this->tearDownPrintableRequests();
        parent::tearDown();
    }

    private function withPurpose(string $fee = '0.00'): Service
    {
        return $this->service(fee: $fee, extra: ['purpose' => 'Purpose']);
    }

    /** The version in the form, as the admin or the resident sees it. */
    private function version(string $route, User $user, Reservation $reservation): string
    {
        $html = $this->signedIn($user)->get(route($route, $reservation))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="version" value="([0-9a-f]{64})"/', $html, $found));

        return $found[1];
    }

    private function correct(Reservation $reservation, array $details, ?string $version = null, string $reason = 'The name was misspelled.')
    {
        $version ??= $this->version('admin.reservations.details.edit', $this->admin, $reservation);
        $details += ['resident_name' => $reservation->fresh()->submitted_name];

        return $this->signedIn($this->admin)->put(route('admin.reservations.details.update', $reservation), ['version' => $version, 'details' => $details, 'correction_reason' => $reason]);
    }

    private function released(string $fee = '50.00'): Reservation
    {
        $reservation = $this->booking($this->withPurpose($fee));
        $this->checkIn($reservation);
        if ($fee !== '0.00') {
            $this->pay($reservation)->assertSessionHasNoErrors();
        }
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasNoErrors();

        return $reservation->fresh();
    }

    private function pdfText(Reservation $reservation): string
    {
        return (new Parser)->parseContent(Storage::disk('local')->get($reservation->fresh()->document->stored_path))->getText();
    }

    private function log(string $event): AuditLog
    {
        return AuditLog::where('action', $event)->latest('id')->firstOrFail();
    }

    private function notice(Reservation $reservation, string $type)
    {
        return $reservation->user->notifications()->where('type', $type)->first();
    }

    private function assertReportsReconcile(): void
    {
        foreach (['collections', 'checkins', 'documents', 'reservations'] as $kind) {
            $this->signedIn($this->admin)->get(route('admin.reports.'.$kind))->assertOk()->assertViewHas('reportError', null);
            $this->get(route('admin.reports.'.$kind.'.export'))->assertOk();
        }
        $this->get(route('admin.activity-log.index'))->assertOk();
        $this->artisan('smartbarangay:reporting-check')->assertSuccessful();
    }

    // 1. Correct details and reprint

    public function test_a_correction_voids_the_old_certificate_and_makes_one_new(): void
    {
        $reservation = $this->booking($this->withPurpose('50.00'));
        $this->checkIn($reservation);
        $this->pay($reservation)->assertSessionHasNoErrors();
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $old = $reservation->fresh()->document;
        $this->get(route('admin.reservations.show', $reservation))->assertSee(route('admin.reservations.details.edit', $reservation));

        $this->correct($reservation, ['resident_name' => 'Maria Santoz'])->assertSessionHasNoErrors();

        $this->assertSame('Replaced by a corrected copy', $old->fresh()->void_reason);
        $this->assertSame([1, 2], [$reservation->document()->count(), ReservationDocument::count()]);
        $this->assertStringContainsString('Maria Santoz', $this->pdfText($reservation));
        Storage::disk('local')->assertExists($old->stored_path);
        // Nothing else moved: status, arrival, payment and QR ticket.
        $fresh = $reservation->fresh();
        $this->assertSame(['Maria Santoz', ReservationStatus::ReadyForPickup, '50.00', null], [$fresh->submitted_name, $fresh->status, $fresh->payment->amount, $fresh->qrTicket->used_at]);
        $this->assertTrue($fresh->arrival()->exists());

        $log = $this->log(ActivityEvents::DETAILS_CORRECTED);
        $this->assertSame([['Resident Name' => 'Maria Santos'], ['Resident Name' => 'Maria Santoz'], 'The name was misspelled.'],
            [$log->old_values['fields'], $log->new_values['fields'], $log->new_values['reason']]);
        $this->get(route('admin.activity-log.index'))->assertSee('Details corrected')->assertSeeInOrder(['Maria Santos', 'Maria Santoz', 'The name was misspelled.']);
        $notice = $this->notice($reservation, ReservationNotifications::RESIDENT_CORRECTED);
        $this->assertStringContainsString('There is no new fee.', $notice->data['message']);
        $this->assertStringNotContainsString('Santoz', $notice->data['message']);

        // The new copy must be printed before the release; the fee is never asked again.
        $this->complete($reservation)->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_NEW_COPY]);
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasNoErrors();
        $this->assertSame(1, ReservationPayment::count());
        $this->assertReportsReconcile();
    }

    public function test_a_released_document_can_be_corrected_for_thirty_days_and_stays_completed(): void
    {
        $reservation = $this->released();
        $used = $reservation->qrTicket->used_at;
        $this->travel(29)->days();
        $this->correct($reservation, ['resident_name' => 'Maria S. Santos'])->assertSessionHasNoErrors();

        $fresh = $reservation->fresh();
        $this->assertSame(ReservationStatus::Completed, $fresh->status);
        $this->assertEquals($used, $fresh->qrTicket->used_at);
        $notice = $this->notice($reservation, ReservationNotifications::RESIDENT_CORRECTED);
        $this->assertTrue((bool) $notice->important);
        $this->assertStringContainsString('It is free.', $notice->data['message']);
        $this->assertNull($fresh->document->printed_at);
        $this->signedIn($this->admin)->get(route('admin.reservations.show', $reservation))->assertSee(route('admin.reservations.document.print', $reservation));
        app(CertificatePrints::class)->printOne($fresh, $this->admin);
        $this->assertNotNull($fresh->document->fresh()->printed_at);
        $this->assertSame([1, 1], [ReservationPayment::count(), $fresh->document()->count()]);
        $this->assertReportsReconcile();

        $this->travel(2)->days();
        $this->signedIn($this->admin)->get(route('admin.reservations.details.edit', $reservation))->assertRedirect();
        $this->correct($reservation, ['resident_name' => 'Too Late'], str_repeat('0', 64))->assertSessionHasErrors('correction');
        $this->assertSame('Maria S. Santos', $reservation->fresh()->submitted_name);
    }

    public function test_the_current_profile_fills_in_the_form_but_saves_nothing_by_itself(): void
    {
        $reservation = $this->booking($this->withPurpose(), 'approved');
        $reservation->user->update(['name' => 'Maria Reyes']);
        $this->signedIn($this->admin)->get(route('admin.reservations.details.edit', ['reservation' => $reservation, 'from' => 'profile']))
            ->assertOk()->assertSee('value="Maria Reyes"', false)->assertSee('Saved now: Maria Santos');
        $this->assertSame('Maria Santos', $reservation->fresh()->submitted_name);
        $this->get(route('admin.reservations.details.edit', $reservation))->assertSee('value="Maria Santos"', false);
        // Not printed yet: the details change and no certificate is made.
        $this->correct($reservation, ['resident_name' => 'Maria Reyes'])->assertSessionHasNoErrors();
        $this->assertSame(0, ReservationDocument::count());
    }

    public function test_a_correction_needs_a_reason_a_change_known_fields_and_the_latest_page(): void
    {
        $reservation = $this->booking($this->withPurpose(), 'approved');
        $version = $this->version('admin.reservations.details.edit', $this->admin, $reservation);
        $this->correct($reservation, ['resident_name' => 'New Name'], $version, '')->assertSessionHasErrors('correction_reason');
        $this->correct($reservation, [], $version)->assertSessionHasErrors('correction');
        $this->correct($reservation, ['resident_name' => ''], $version)->assertSessionHasErrors('details.resident_name');
        $this->correct($reservation, ['role' => 'admin'], $version)->assertSessionHasErrors('details');
        $this->assertSame(0, AuditLog::where('action', ActivityEvents::DETAILS_CORRECTED)->count());
        $this->correct($reservation, ['resident_name' => 'First Save'], $version)->assertSessionHasNoErrors();
        $this->correct($reservation, ['resident_name' => 'Old Page'], $version)->assertSessionHasErrors(['correction' => CertificateCorrections::CHANGED]);
        $this->assertSame('First Save', $reservation->fresh()->submitted_name);
        $this->signedIn($reservation->user)->put(route('admin.reservations.details.update', $reservation), [])->assertForbidden();
    }

    public function test_a_failed_new_certificate_changes_nothing(): void
    {
        $reservation = $this->booking($this->withPurpose());
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $old = $reservation->fresh()->document;
        $version = $this->version('admin.reservations.details.edit', $this->admin, $reservation);
        $files = Storage::disk('local')->allFiles('reservation-documents');
        foreach (array_diff(Storage::disk('local')->allFiles(), $files) as $master) {
            Storage::disk('local')->delete($master);
        }
        $this->correct($reservation, ['resident_name' => 'Not Saved'], $version)->assertSessionHasErrors();
        $this->assertSame([null, 'Maria Santos'], [$old->fresh()->voided_at, $reservation->fresh()->submitted_name]);
        $this->assertSame($files, Storage::disk('local')->allFiles('reservation-documents'));
        $this->assertSame(0, AuditLog::where('action', ActivityEvents::DETAILS_CORRECTED)->count());
        $this->assertNull($this->notice($reservation, ReservationNotifications::RESIDENT_CORRECTED));
    }

    public function test_reprint_without_changes_replaces_a_missing_file(): void
    {
        $reservation = $this->booking($this->withPurpose());
        $url = route('admin.reservations.certificate.replace', $reservation);
        $this->signedIn($this->admin)->post($url, ['reprint_reason' => 'The paper was torn.'])->assertSessionHasErrors('correction');
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $old = $reservation->fresh()->document;
        Storage::disk('local')->delete($old->stored_path);
        $this->post($url, ['reprint_reason' => ''])->assertSessionHasErrors('reprint_reason');
        $this->post($url, ['reprint_reason' => 'The file is missing.'])->assertSessionHasNoErrors();
        $this->assertNotNull($old->fresh()->voided_at);
        $this->assertStringContainsString('Maria Santos', $this->pdfText($reservation));
        $this->assertSame('The file is missing.', $this->log(ActivityEvents::CERTIFICATE_REPLACED)->new_values['reason']);
        // Before the release the resident has no old copy, so there is nothing to tell them.
        $this->assertNull($this->notice($reservation, ReservationNotifications::RESIDENT_CORRECTED));
        $this->assertReportsReconcile();
    }

    // 2. Return for correction

    private function underReview(): Reservation
    {
        $reservation = $this->booking($this->withPurpose(), 'under_review', '2026-12-14');
        $snapshot = $reservation->requirementSnapshots()->make();
        $snapshot->forceFill(['name' => 'Valid ID', 'is_required' => true])->save();
        $path = 'reservation-attachments/'.$reservation->id.'/'.str_repeat('b', 40).'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 old');
        $reservation->attachments()->create(['reservation_requirement_id' => $snapshot->id, 'original_filename' => 'old-id.pdf', 'stored_path' => $path,
            'mime_type' => 'application/pdf', 'file_size' => 12]);

        return $reservation->fresh();
    }

    private function giveBack(Reservation $reservation, string $message = 'Your ID photo is blurry. Please upload a clearer one.')
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.return.store', $reservation), ['correction_message' => $message, 'expected_status' => 'under_review']);
    }

    private function edit(Reservation $reservation, array $data)
    {
        $version = $this->version('resident.reservations.edit', $reservation->user->fresh(), $reservation);

        return $this->signedIn($reservation->user->fresh())->put(route('resident.reservations.update', $reservation), ['version' => $version, ...$data]);
    }

    public function test_review_before_a_correction_response_needs_an_office_note(): void
    {
        $record = $this->underReview();
        $this->giveBack($record)->assertSessionHasNoErrors();
        $url = route('admin.reservations.status', $record);
        $data = ['expected_status' => 'pending', 'status' => 'under_review'];
        $this->signedIn($this->admin)->patch($url, $data)->assertSessionHasErrors('status');
        $this->assertTrue($record->fresh()->needsCorrection());
        $this->signedIn($this->admin)->patch($url, $data + ['notes' => 'Office verified the original in person.'])->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::UnderReview, $record->fresh()->status);
    }

    public function test_return_for_correction_round_trip(): void
    {
        $reservation = $this->underReview();
        $this->giveBack($reservation, 'short')->assertSessionHasErrors('correction_message');
        $this->giveBack($reservation)->assertSessionHasNoErrors();
        $fresh = $reservation->fresh();
        $this->assertSame([ReservationStatus::Pending, $reservation->schedule_id, true], [$fresh->status, $fresh->schedule_id, $fresh->needsCorrection()]);
        $this->assertSame(1, $fresh->schedule->occupiedReservations()->count());
        $this->assertTrue((bool) $this->notice($reservation, ReservationNotifications::RESIDENT_RETURNED)->important);
        Mail::assertQueued(BrandedEmail::class, fn (BrandedEmail $mail) => str_contains($mail->render(), 'Your ID photo is blurry.'));
        $this->assertSame(0, app(AdminAttention::class)->requestsToReview());

        $this->signedIn($reservation->user)->get('/resident/home')->assertOk()->assertSee('data-attention-item="request_correction"', false);
        $this->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee('Correct my request')->assertSee('Your ID photo is blurry.')->assertSee('Returned for correction');
        $this->get(route('resident.reservations.index'))->assertOk()->assertSee('The office needs a correction.');
        $this->get(route('resident.reservations.edit', $reservation))->assertOk()->assertSee('What the office asked')->assertSee('old-id.pdf');

        $this->edit($reservation, [])->assertSessionHasErrors('correction');
        $answer = $reservation->documentAnswers->first(fn ($answer) => $answer->field_snapshot['name'] === 'purpose');
        $requirement = $reservation->requirementSnapshots()->first();
        $this->edit($reservation, ['details' => ['answer_'.$answer->id => 'School enrollment', 'resident_name' => 'Hacked Name'],
            'attachments' => [$requirement->id => UploadedFile::fake()->image('new-id.jpg', 60, 60)]])->assertSessionHasNoErrors();

        $fresh = $reservation->fresh();
        $this->assertSame(['School enrollment', 'Maria Santos', ReservationStatus::Pending], [$answer->fresh()->answer, $fresh->submitted_name, $fresh->status]);
        $this->assertTrue($fresh->wasCorrected());
        $this->assertSame([['new-id.jpg'], ['old-id.pdf']], [$fresh->attachments->pluck('original_filename')->all(), $fresh->replacedAttachments->pluck('original_filename')->all()]);
        $this->assertSame(1, $this->freshAttention()->requestsToReview());
        $this->assertSame(1, $this->admin->notifications()->where('type', ReservationNotifications::ADMIN_CORRECTED)->count());
        $log = $this->log(ActivityEvents::REQUEST_EDITED);
        $this->assertSame([$reservation->user_id, ['Valid ID'], ['Purpose' => 'School enrollment']], [$log->user_id, $log->new_values['files'], $log->new_values['fields']]);

        // The replaced file is history for the office and its owner, and private for everyone else.
        $old = $fresh->replacedAttachments->first();
        $this->signedIn($this->admin)->get(route('admin.reservations.show', $reservation))->assertOk()->assertSee('Corrected by the resident')->assertSee('old-id.pdf');
        $this->get(route('admin.reservations.attachments.download', [$reservation, $old]))->assertOk();
        $this->signedIn($this->resident('Someone Else'))->get(route('resident.reservations.attachments.download', [$reservation, $old]))->assertNotFound();
        $this->assertReportsReconcile();
    }

    private function freshAttention(): AdminAttention
    {
        $this->app->forgetInstance(AdminAttention::class);
        $this->app->forgetScopedInstances();

        return app(AdminAttention::class);
    }

    public function test_the_resident_edits_only_their_own_pending_request(): void
    {
        $reservation = $this->underReview();
        $url = route('resident.reservations.update', $reservation);
        $this->signedIn($reservation->user)->get(route('resident.reservations.edit', $reservation))->assertRedirect(route('resident.reservations.show', $reservation));
        $this->put($url, ['version' => str_repeat('0', 64)])->assertSessionHasErrors('correction');
        $this->giveBack($reservation)->assertSessionHasNoErrors();
        $this->giveBack($reservation)->assertSessionHasErrors('correction');
        $this->signedIn($reservation->user)->put($url, ['version' => str_repeat('0', 64)])->assertSessionHasErrors('correction');
        $this->edit($reservation, ['attachments' => [$reservation->requirementSnapshots()->first()->id => UploadedFile::fake()->create('bad.exe', 10)]])->assertSessionHasErrors();
        $this->assertSame(1, $reservation->submittedFiles()->count());
        $this->assertFalse($reservation->fresh()->wasCorrected());
        $this->signedIn($this->resident('Someone Else'))->get(route('resident.reservations.edit', $reservation))->assertNotFound();
        $this->put($url, ['version' => str_repeat('0', 64)])->assertNotFound();
    }

    // 3. Reopen

    private function reject(Reservation $reservation): void
    {
        $this->signedIn($this->admin)->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'under_review', 'status' => 'rejected',
            'resident_message' => 'The ID does not match.', 'notes' => 'Wrong ID'])->assertSessionHasNoErrors();
    }

    public function test_a_rejected_request_returns_to_under_review(): void
    {
        $reservation = $this->booking($this->service(), 'under_review', '2026-12-14');
        $this->reject($reservation);
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Rejected by mistake?')->assertDontSee('name="pickup_date"', false);
        $this->reopen($reservation)->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::UnderReview, $reservation->fresh()->status);
        $this->assertStringContainsString('your appointment stays the same', $this->notice($reservation, ReservationNotifications::RESIDENT_REOPENED)->data['message']);
        $this->signedIn($reservation->user)->get(route('resident.reservations.show', $reservation))->assertSee('Reopened — Under Review');
        $this->signedIn($this->admin)->get(route('admin.activity-log.index'))->assertSee('Request reopened');
        $this->assertReportsReconcile();
    }

    public static function earlierStatuses(): array
    {
        return [['pending'], ['under_review'], ['approved'], ['ready_for_pickup']];
    }

    #[DataProvider('earlierStatuses')]
    public function test_a_closed_day_cancellation_returns_to_the_earlier_status(string $status): void
    {
        $reservation = $this->booking($this->service(), $status, '2026-12-14');
        DB::transaction(fn () => app(ReservationFollowups::class)->cancelForClosedDay($this->admin, $reservation, 'Closed by mistake'));
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
        $this->reopen($reservation)->assertSessionHasNoErrors();
        $this->assertSame($status, $reservation->fresh()->status->value);
    }

    public function test_an_office_cancellation_can_be_reopened(): void
    {
        $reservation = $this->booking($this->service(), 'approved', '2026-12-14');
        app(ReservationFollowups::class)->officeCancel($this->admin, $reservation->id, 'A requirement could not be verified.', 'approved');
        $this->reopen($reservation)->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Approved, $reservation->fresh()->status);
    }

    public function test_a_session_that_is_over_full_or_off_blocks_the_reopening(): void
    {
        $reservation = $this->booking($this->service(), 'under_review', '2026-12-14');
        $this->reject($reservation);
        $slot = $reservation->schedule;
        $slot->update(['capacity' => 1]);
        $taker = $this->booking($this->service('Barangay ID'), 'pending', '2026-12-14', $this->resident('Took The Place'));
        $this->reopen($reservation)->assertSessionHasErrors('followup');
        $this->get(route('admin.reservations.show', $reservation))->assertSee('is full now')->assertDontSee('name="reopen_reason"', false);
        $taker->update(['status' => ReservationStatus::Cancelled]);
        $slot->update(['is_active' => false]);
        $this->reopen($reservation)->assertSessionHasErrors('followup');
        $slot->update(['is_active' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'Asia/Manila'));
        $this->reopen($reservation)->assertSessionHasErrors('followup');
        $this->assertSame(ReservationStatus::Rejected, $reservation->fresh()->status);
    }

    public function test_another_open_request_or_a_deactivated_account_blocks_the_reopening(): void
    {
        $service = $this->service();
        $reservation = $this->booking($service, 'under_review', '2026-12-14');
        $this->reject($reservation);
        $reservation->user->forceFill(['is_active' => false])->save();
        $this->reopen($reservation)->assertSessionHasErrors('followup');
        $this->get(route('admin.reservations.show', $reservation))->assertSee('account is deactivated');
        $reservation->user->forceFill(['is_active' => true])->save();
        $newer = $this->booking($service, 'pending', '2026-12-15', $reservation->user);
        $this->reopen($reservation)->assertSessionHasErrors('followup');
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Open request #'.$newer->id);
        $newer->update(['status' => ReservationStatus::Cancelled]);
        $this->reopen($reservation)->assertSessionHasNoErrors();
    }

    public function test_what_the_resident_cancelled_is_never_reopened(): void
    {
        $asked = $this->booking($this->service(), 'approved', '2026-12-14');
        $followups = app(ReservationFollowups::class);
        $request = $followups->requestCancellation($asked->user, $asked->id, 'I no longer need it');
        $followups->reviewCancellation($this->admin, $asked->id, $request->id, 'approved', 'Approved as you asked.', 'approved');
        $this->reopen($asked)->assertSessionHasErrors('followup');
        $this->get(route('admin.reservations.show', $asked))->assertDontSee('data-reopen-request', false);
        $this->assertSame(ReservationStatus::Cancelled, $asked->fresh()->status);
    }

    public function test_closed_without_release_is_ready_again_without_a_slot(): void
    {
        $reservation = $this->booking($this->service());
        $this->checkIn($reservation);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00:00', 'Asia/Manila'));
        app(ReservationFollowups::class)->closeWithoutRelease($this->admin, $reservation->id, 'The resident left and did not return.', 'ready_for_pickup');
        $this->reopen($reservation)->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::ReadyForPickup, $reservation->fresh()->status);
        // The arrival was kept, so it can simply be printed and released.
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasNoErrors();
        $this->assertReportsReconcile();
    }

    // 4. Pickup day set by the office

    private function setDay(Reservation $reservation, string $date)
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.pickup-day.store', $reservation), ['office_pickup_date' => $date]);
    }

    public function test_the_office_sets_the_pickup_day_after_a_call(): void
    {
        $reservation = $this->booking($this->service(), date: '2026-12-11');
        $this->slot('2026-12-15', '08:00:00', '17:00:00');
        $this->setDay($reservation, '2026-12-25')->assertSessionHasErrors('pickup');
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Set another pickup day');
        $this->setDay($reservation, '2026-12-15')->assertSessionHasNoErrors();
        $fresh = $reservation->fresh();
        $this->assertSame(['2026-12-15', '2026-12-11'], [$fresh->expected_date->toDateString(), $fresh->appointment_date->toDateString()]);
        $this->assertTrue((bool) $this->notice($reservation, PickupPlans::DAY_SET_TYPE)->important);
        $log = $this->log(ActivityEvents::PICKUP_DAY_CHANGED);
        $this->assertSame([$this->admin->id, '2026-12-15'], [$log->user_id, $log->new_values['pickup_day']]);
        $this->get(route('admin.activity-log.index'))->assertSee('The office set the pickup day');
        $this->get(route('admin.reservations.show', $reservation))->assertSee('The document will be picked up on December 15, 2026.');

        // The day before: the usual reminder. On the day: in Print today.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:05:00', 'Asia/Manila'));
        $before = $reservation->user->notifications()->count();
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->assertSame($before + 1, $reservation->user->notifications()->count());
        $this->travelTo(CarbonImmutable::parse('2026-12-15 08:00:00', 'Asia/Manila'));
        $this->signedIn($this->admin)->get(route('admin.print-queue.index'))->assertOk()->assertSee('Maria Santos');

        // Once the resident is checked in, no other day is needed.
        $this->checkIn($reservation);
        $this->setDay($reservation, '2026-12-15')->assertSessionHasErrors('pickup');
    }

    public function test_reopening_can_set_the_pickup_day(): void
    {
        $reservation = $this->booking($this->service());
        $this->slot('2026-12-15', '08:00:00', '17:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Manila'));
        $this->markMissed($reservation)->assertSessionHasNoErrors();
        $this->get(route('admin.reservations.show', $reservation))->assertSee('value="2026-12-15"', false);
        $post = fn (string $date) => $this->signedIn($this->admin)->post(route('admin.reservations.reopen.store', $reservation), ['reopen_reason' => 'The resident called.', 'pickup_date' => $date]);
        $post('2026-12-13')->assertSessionHasErrors('pickup');
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
        $post('2026-12-15')->assertSessionHasNoErrors();
        $this->assertSame([ReservationStatus::ReadyForPickup, '2026-12-15', PickupResponse::CannotAttend],
            [$reservation->fresh()->status, $reservation->fresh()->expected_date->toDateString(), $reservation->fresh()->pickup_response]);
        $this->assertStringContainsString('Come on December 15, 2026', $this->notice($reservation, ReservationNotifications::RESIDENT_REOPENED)->data['message']);
        $this->assertNull($this->notice($reservation, PickupPlans::DAY_SET_TYPE));
        $this->signedIn($reservation->user)->get(route('resident.reservations.show', $reservation))->assertOk()->assertSee('Pickup on another day.')->assertDontSee('Reopened after a missed pickup.');
    }

    // 5. Void a wrong payment

    private function voidPayment(Reservation $reservation, array $data = [])
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.payment.void', $reservation),
            [...['payment_id' => $reservation->payment()->value('id') ?? 0, 'void_reason' => 'Recorded on the wrong request.', 'current_password' => 'password'], ...$data]);
    }

    public function test_a_wrong_payment_is_voided_and_the_correct_one_recorded(): void
    {
        $reservation = $this->booking($this->service(fee: '50.00'));
        $this->checkIn($reservation);
        $this->voidPayment($reservation)->assertSessionHasErrors('void_payment');
        $this->pay($reservation)->assertSessionHasNoErrors();
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Recorded by mistake?');
        $this->voidPayment($reservation, ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->voidPayment($reservation, ['void_reason' => ''])->assertSessionHasErrors('void_reason');
        $this->voidPayment($reservation, ['payment_id' => 999])->assertSessionHasErrors('void_payment');
        $this->assertSame(0, ReservationPayment::whereNotNull('voided_at')->count());
        $this->voidPayment($reservation)->assertSessionHasNoErrors();

        $void = ReservationPayment::sole();
        $this->assertSame([$this->admin->id, 'Recorded on the wrong request.'], [$void->voided_by, $void->void_reason]);
        $this->assertNotSame(PaymentStatus::Paid, app(ReservationPayments::class)->status($reservation->fresh()));
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasErrors('status');
        $report = $this->signedIn($this->admin)->get(route('admin.reports.collections'))->assertOk()->assertSee('1 void payment was recorded by mistake', false)->viewData('report');
        $this->assertSame(1, $report['voided_count']);
        $this->assertSame(0, $report['count']);

        $this->pay($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [ReservationPayment::count(), ReservationPayment::valid()->count()]);
        $this->voidPayment($reservation)->assertSessionHasErrors('void_payment');
        $log = $this->log(ActivityEvents::PAYMENT_VOIDED);
        $this->assertSame(['50.00', 'Recorded on the wrong request.'], [$log->old_values['amount'], $log->new_values['reason']]);
        $this->assertStringContainsString('no longer counts', $this->notice($reservation, ReservationNotifications::RESIDENT_PAYMENT_VOIDED)->data['message']);
        $this->signedIn($reservation->user)->get(route('resident.reservations.show', $reservation))->assertOk()->assertDontSee('Recorded on the wrong request.');
        $this->post(route('admin.reservations.payment.void', $reservation), [])->assertForbidden();
        $this->assertReportsReconcile();
    }

    public function test_a_payment_record_changes_only_by_voiding_it_once(): void
    {
        $reservation = $this->booking($this->service(fee: '50.00'));
        $this->checkIn($reservation);
        $this->pay($reservation)->assertSessionHasNoErrors();
        $payment = ReservationPayment::sole();
        $this->assertThrows(fn () => $payment->fresh()->forceFill(['amount' => '10.00'])->save());
        $this->assertThrows(fn () => $payment->fresh()->delete());
        $this->assertThrows(fn () => $payment->replicate(['valid_reservation_id'])->save());
        $this->voidPayment($reservation)->assertSessionHasNoErrors();
        $this->assertThrows(fn () => $payment->fresh()->forceFill(['voided_at' => null])->save());
    }

    // 6. Small fixes

    public function test_the_resident_withdraws_a_cancellation_request(): void
    {
        $reservation = $this->booking($this->service(), 'approved', '2026-12-14');
        $url = route('resident.reservations.cancellation-requests.withdraw', $reservation);
        $this->signedIn($reservation->user)->post($url)->assertSessionHasErrors('followup');
        app(ReservationFollowups::class)->requestCancellation($reservation->user, $reservation->id, 'I thought I was leaving');
        $this->signedIn($this->admin)->get(route('admin.reservations.show', $reservation))
            ->assertOk()->assertSee('Review cancellation')->assertDontSee('data-ready-modal', false);
        $this->signedIn($this->admin)->patch(route('admin.reservations.status', $reservation), [
            'expected_status' => 'approved', 'status' => 'ready_for_pickup', 'confirm_ready' => 1,
        ])->assertSessionHasErrors(['status' => 'Review the pending cancellation request first.']);
        $this->signedIn($reservation->user)->get(route('resident.reservations.show', $reservation))->assertSee('Keep my request');
        $this->signedIn($this->resident('Someone Else'))->post($url)->assertNotFound();
        $this->signedIn($reservation->user)->post($url)->assertSessionHasNoErrors();
        $this->assertSame([0, ReservationStatus::Approved], [Reservation::withPendingCancellation()->count(), $reservation->fresh()->status]);
        $this->assertSame(1, $this->admin->notifications()->where('data->title', 'Cancellation Withdrawn')->count());
        $this->get(route('resident.reservations.show', $reservation))->assertOk()->assertSee('Withdrawn');
        // They may ask again later.
        app(ReservationFollowups::class)->requestCancellation($reservation->user, $reservation->id, 'Now I am really leaving');
        $this->assertSame(1, Reservation::withPendingCancellation()->count());
    }

    public function test_the_finalized_report_marks_void_certificates_and_does_not_count_them(): void
    {
        $reservation = $this->released('0.00');
        $this->correct($reservation, ['resident_name' => 'Maria S. Santos'])->assertSessionHasNoErrors();
        $page = $this->signedIn($this->admin)->get(route('admin.reports.documents'))->assertOk()->assertSee('Void');
        $report = $page->viewData('report');
        $this->assertSame([1, 1, 2], [$report['count'], $report['voided'], $report['events']->total()]);
        $csv = $this->get(route('admin.reports.documents.export'))->streamedContent();
        $this->assertStringContainsString('Certificate Status', $csv);
        $this->assertSame([1, 1], [preg_match_all('/Void"?\R/', $csv), preg_match_all('/Valid"?\R/', $csv)]);
    }

    // Migration

    public function test_the_migration_rolls_back_only_without_void_payments(): void
    {
        $migration = require database_path('migrations/2026_12_17_000046_allow_corrections.php');
        $reservation = $this->booking($this->service(fee: '50.00'));
        $this->checkIn($reservation);
        $this->pay($reservation)->assertSessionHasNoErrors();
        $migration->down();
        $this->assertSame(50.0, (float) DB::table('reservation_payments')->value('amount'));
        $migration->up();
        $this->voidPayment($reservation)->assertSessionHasNoErrors();
        $this->expectException(RuntimeException::class);
        $migration->down();
    }
}
