<?php

namespace Tests\Feature;

use App\Enums\PickupResponse;
use App\Enums\ReservationStatus;
use App\Mail\BrandedEmail;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\CertificatePrints;
use App\Services\GeneratedReservationDocuments;
use App\Services\PickupPlans;
use App\Services\PrintQueue;
use App\Services\ReservationFollowups;
use App\Services\ReservationNotifications;
use App\Services\ReservationTransitions;
use App\Services\ScheduledNotifications;
use App\Support\ActivityEvents;
use App\Support\PaymentFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tfpdf\Fpdi;
use Smalot\PdfParser\Parser;
use Tests\Support\PrintableRequests;
use Tests\TestCase;

/** The office prints before the resident arrives, asks who will come, and can give a missed request another chance. */
class PrintBeforeArrivalTest extends TestCase
{
    use \Tests\Support\ReviewsClosures;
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

    private function answer(Reservation $reservation, int $coming)
    {
        return $this->signedIn($reservation->user)->post(route('resident.reservations.pickup.answer', $reservation), ['coming' => $coming]);
    }

    private function chooseDay(Reservation $reservation, string $date)
    {
        return $this->signedIn($reservation->user)->post(route('resident.reservations.pickup.day', $reservation), ['pickup_date' => $date]);
    }

    /** @return array{0: list<int>, 1: list<int>, 2: list<int>} main, printed, others */
    private function lists(string $day = '2026-12-10'): array
    {
        $list = app(PrintQueue::class)->day(CarbonImmutable::parse($day, 'Asia/Manila'));

        return array_map(fn ($rows) => $rows->pluck('reservation.id')->all(), [$list->main(), $list->printed(), $list->others()]);
    }

    // 1. Printing

    public function test_print_works_from_approved_and_ready_without_check_in_or_payment(): void
    {
        $service = $this->service(fee: '50.00');
        foreach (['approved', 'ready_for_pickup'] as $status) {
            $reservation = $this->booking($service, $status);
            $this->signedIn($this->admin)->get(route('admin.reservations.show', $reservation))->assertOk()
                ->assertSee(route('admin.reservations.document.print-now', $reservation), false)->assertSee('Print now');
            $page = $this->printNow($reservation)->assertSessionHasNoErrors()->headers->get('Location');
            $this->get($page)->assertOk()->assertSee('Print Certificate');
            $this->assertStringStartsWith('%PDF', $this->get($page.'/pdf')->assertOk()->getContent());

            $document = $reservation->fresh()->document;
            $this->assertSame([$this->admin->id, $status], [$document->printed_by, $reservation->fresh()->status->value]);
            $first = $document->printed_at;
            // Printing again gives the same file; the first print time stays.
            $this->travel(5)->minutes();
            $this->printNow($reservation)->assertSessionHasNoErrors();
            $this->assertSame(1, ReservationDocument::where('reservation_id', $reservation->id)->count());
            $this->assertEquals($first, $document->fresh()->printed_at);
            $this->assertSame(2, AuditLog::where('action', ActivityEvents::CERTIFICATE_PRINTED)->where('target_id', $reservation->id)->count());
        }
    }

    public function test_an_approved_request_prints_only_when_its_files_are_complete(): void
    {
        $reservation = $this->booking($this->service(), 'approved');
        $requirement = $reservation->requirementSnapshots()->make();
        $requirement->forceFill(['name' => 'Valid ID', 'is_required' => true])->save();
        $this->printNow($reservation)->assertSessionHasErrors(['document' => GeneratedReservationDocuments::DETAILS_REQUIRED]);
        $this->assertDatabaseCount('reservation_documents', 0);
        $this->get(route('admin.reservations.show', $reservation))->assertSee(GeneratedReservationDocuments::DETAILS_REQUIRED);
    }

    public function test_pay_first_and_payment_data_lock_the_print_until_the_payment_is_recorded(): void
    {
        $payFirst = $this->booking($this->service(fee: '50.00'));
        $payFirst->user->forceFill(['pay_first_before_printing' => true])->save();
        $withReceipt = $this->booking($this->service('Business Clearance', '80.00', ['or_number' => 'OR Number']), owner: $this->resident('Jose Rizal'));

        foreach ([[$payFirst, GeneratedReservationDocuments::PAY_FIRST], [$withReceipt, GeneratedReservationDocuments::PRINTS_PAYMENT]] as [$reservation, $reason]) {
            $this->printNow($reservation)->assertSessionHasErrors(['document' => $reason]);
            $this->get(route('admin.reservations.show', $reservation))->assertSee($reason);
            $this->assertNull($reservation->fresh()->document);
            $this->checkIn($reservation);
            $this->pay($reservation)->assertSessionHasNoErrors();
            $this->printNow($reservation)->assertSessionHasNoErrors();
            $this->assertNotNull($reservation->fresh()->document->printed_at);
        }
    }

    public function test_ready_requires_print_or_payment_first_and_preserves_manual_release_rules(): void
    {
        $record = $this->booking($this->service(fee: '50.00'), 'approved');
        $ready = fn () => $this->signedIn($this->admin)->patch(route('admin.reservations.status', $record),
            ['status' => 'ready_for_pickup', 'expected_status' => 'approved', 'confirm_ready' => '1']);
        $this->signedIn($this->admin)->get(route('admin.reservations.show', $record))
            ->assertOk()->assertSee('Check certificate')->assertDontSee('data-ready-modal', false);
        $ready()->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
        $this->assertSame(ReservationStatus::Approved, $record->fresh()->status);
        $record->user->forceFill(['pay_first_before_printing' => true])->save();
        $ready()->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::ReadyForPickup, $record->fresh()->status);
        $this->assertStringContainsString('ready for payment', \App\Support\PickupWording::ready($record->fresh()));
        $this->checkIn($record);
        $this->pay($record)->assertSessionHasNoErrors();
        $this->complete($record)->assertSessionHasErrors('status');
        $this->printNow($record)->assertSessionHasNoErrors();
        $this->complete($record)->assertSessionHasNoErrors();
    }

    public function test_missing_preserved_source_cannot_fall_back_to_manual_release(): void
    {
        $record = $this->booking($this->service());
        $this->checkIn($record);
        Storage::disk('local')->delete($record->document_template_snapshot['source']['path']);
        $this->complete($record)->assertSessionHasErrors('status');
        $this->assertSame(ReservationStatus::ReadyForPickup, $record->fresh()->status);
    }

    public function test_only_real_payment_fields_count_as_payment_data(): void
    {
        foreach (['OR Number', 'O.R. No.', 'official_receipt', 'Amount Paid', 'payment_date', 'Date Paid', 'Receipt No.'] as $name) {
            $this->assertTrue(PaymentFields::matches($name), $name);
        }
        foreach (['Mother or Father name', 'Purpose', 'Monthly income', 'Resident Name', 'Reason or number of days', 'Date issued'] as $name) {
            $this->assertFalse(PaymentFields::matches($name), $name);
        }
    }

    public function test_release_still_needs_check_in_payment_and_a_certificate(): void
    {
        $reservation = $this->booking($this->service(fee: '50.00'));
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasErrors('status');
        $this->pay($reservation)->assertSessionHasErrors('payment'); // payment waits for the check-in, as before
        $this->checkIn($reservation);
        $this->complete($reservation)->assertSessionHasErrors('status');
        $this->pay($reservation)->assertSessionHasNoErrors();
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Check a valid ID before releasing');
        $this->complete($reservation)->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);

        $bare = $this->booking($this->service('Indigency'), owner: $this->resident('Jose Rizal'));
        $this->checkIn($bare);
        $this->get(route('admin.reservations.show', $bare))->assertOk()->assertSee('Print now');
        $this->complete($bare)->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
    }

    public function test_residents_never_reach_the_final_pdf_or_the_office_pages(): void
    {
        $reservation = $this->booking($this->service());
        $token = $this->printNow($reservation)->headers->get('Location');
        $resident = $reservation->user;
        foreach (['show', 'pdf', 'download'] as $action) {
            $this->signedIn($resident)->get(route('resident.reservations.generated.'.$action, $reservation))->assertNotFound();
        }
        foreach ([$token, $token.'/pdf', route('admin.print-queue.index'), route('admin.reservations.document.print', $reservation)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.reservations.document.print-now', $reservation))->assertForbidden();
        $this->post(route('admin.print-queue.print'))->assertForbidden();
        $this->patch(route('admin.users.pay-first', $resident), ['pay_first' => 1])->assertForbidden();
        $this->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee('Your request is ready. Come on your appointment day with your QR ticket and a valid ID.');
    }

    // 2. Print queue

    public function test_print_today_lists_who_will_come_and_hides_the_rest(): void
    {
        $service = $this->service();
        $confirmed = $this->booking($service, 'approved', owner: $this->resident('Ana Confirmed'));
        $confirmed->forceFill(['pickup_response' => PickupResponse::Confirmed])->save();
        $recent = $this->booking($service, owner: $this->resident('Ben Recent'), bookedAt: CarbonImmutable::now('UTC')->subHours(3));
        $silent = $this->booking($service, owner: $this->resident('Cora Silent'));
        $away = $this->booking($service, owner: $this->resident('Dan Away'));
        $away->forceFill(['pickup_response' => PickupResponse::CannotAttend])->save();
        $payFirst = $this->booking($this->service('Permit', '50.00'), owner: $this->resident('Eva Payfirst'), bookedAt: CarbonImmutable::now('UTC')->subHour());
        $payFirst->user->forceFill(['pay_first_before_printing' => true])->save();
        $receipt = $this->booking($this->service('Business Clearance', '80.00', ['amount_paid' => 'Amount Paid']), owner: $this->resident('Fe Receipt'), bookedAt: CarbonImmutable::now('UTC')->subHour());
        $tomorrow = $this->booking($service, date: '2026-12-11', owner: $this->resident('Gio Tomorrow'));
        $tomorrow->forceFill(['pickup_response' => PickupResponse::Confirmed])->save();

        $this->assertSame([[$confirmed->id, $recent->id], [], [$silent->id, $away->id, $payFirst->id, $receipt->id]], $this->lists());
        $page = $this->signedIn($this->admin)->get(route('admin.print-queue.index'))->assertOk()->assertSee('2 certificates to print today')
            ->assertSee('Print all (2)')->assertSee('4 others will be printed when they arrive')->assertDontSee('Gio Tomorrow');
        $others = explode('data-print-others', $page->getContent())[1];
        $this->assertStringContainsString(route('admin.reservations.document.print-now', $silent), $others, 'Not confirmed can still be printed.');
        $this->assertStringNotContainsString(route('admin.reservations.document.print-now', $payFirst), $others);
        $this->get(route('admin.print-queue.index', ['date' => '2026-12-11']))->assertOk()->assertSee('Gio Tomorrow')->assertDontSee('Ana Confirmed');
        $this->get(route('admin.print-queue.index', ['date' => 'nonsense']))->assertRedirect();

        $item = collect(app(AdminAttention::class)->items(fresh: true))->firstWhere('key', 'print');
        $this->assertSame(['Print today', 2, route('admin.print-queue.index')], [$item->label, $item->count, $item->url]);
        $this->artisan('smartbarangay:admin-daily-summary')->assertSuccessful();
        $this->assertStringContainsString('2 certificates to print', $this->admin->notifications()->sole()->data['message']);
    }

    public function test_print_all_makes_one_pdf_identical_to_single_prints_and_mark_all_ready_follows(): void
    {
        $service = $this->service();
        $requests = collect(['Ana Reyes', 'Ben Cruz', 'Cora Diaz'])->map(function (string $name, int $index) use ($service) {
            $reservation = $this->booking($service, $index === 2 ? 'ready_for_pickup' : 'approved', owner: $this->resident($name));
            $reservation->forceFill(['pickup_response' => PickupResponse::Confirmed])->save();

            return $reservation;
        });
        $url = $this->signedIn($this->admin)->post(route('admin.print-queue.print'), ['date' => '2026-12-10'])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Certificates for December 10, 2026');
        $combined = $this->get($url.'/pdf')->assertOk()->getContent();

        // Two pages for each certificate, in the size and with the content of the single file.
        $reader = new Fpdi;
        $this->assertSame(6, $reader->setSourceFile(StreamReader::createByString($combined)));
        $single = $requests->map(fn (Reservation $reservation) => app(GeneratedReservationDocuments::class)->bytes($reservation->fresh()));
        $other = new Fpdi;
        foreach ($single as $index => $bytes) {
            $this->assertSame(2, $other->setSourceFile(StreamReader::createByString($bytes)));
            foreach ([1, 2] as $page) {
                $this->assertEqualsWithDelta($other->getTemplateSize($other->importPage($page)), $reader->getTemplateSize($reader->importPage($index * 2 + $page)), 0.01);
            }
            $parser = new Parser;
            $this->assertSame(trim($parser->parseContent($bytes)->getPages()[0]->getText()), trim($parser->parseContent($combined)->getPages()[$index * 2]->getText()));
        }
        $this->assertSame(3, AuditLog::where('action', ActivityEvents::CERTIFICATE_PRINTED)->count());
        $this->assertSame([[], $requests->pluck('id')->all(), []], $this->lists());
        $this->post(route('admin.print-queue.print'), ['date' => '2026-12-10'])->assertSessionHasErrors('print');

        $ids = $requests->take(2)->pluck('id')->all();
        $notPrinted = $this->booking($service, 'approved', owner: $this->resident('Dan Waiting'));
        $this->get(route('admin.print-queue.index'))->assertSee('Mark all Ready (2)')->assertSee('Printed and signed');
        $this->post(route('admin.print-queue.ready'), ['ids' => $ids])->assertSessionHasErrors('confirm_signed');
        $this->post(route('admin.print-queue.ready'), ['ids' => [...$ids, $requests[2]->id, $notPrinted->id], 'confirm_signed' => 1])
            ->assertSessionHas('status', '2 requests are now Ready for Pickup. The residents were notified.');
        $this->assertSame(['ready_for_pickup', 'ready_for_pickup', 'ready_for_pickup', 'approved'],
            [...$requests->map(fn ($r) => $r->fresh()->status->value), $notPrinted->fresh()->status->value]);
        $this->assertSame(1, $requests[0]->user->notifications()->where('type', 'resident.ready_for_pickup')->count());
        $this->assertSame(0, $requests[2]->user->notifications()->count());
    }

    public function test_a_damaged_certificate_stays_on_the_list_and_the_others_are_printed(): void
    {
        $service = $this->service();
        $bad = $this->booking($service, owner: $this->resident('Ana Damaged'));
        $good = $this->booking($service, owner: $this->resident('Ben Fine'));
        Reservation::whereKey([$bad->id, $good->id])->update(['pickup_response' => 'confirmed']);
        $document = app(GeneratedReservationDocuments::class)->ensure($bad, $this->admin);
        Storage::disk('local')->put($document->stored_path, str_repeat('x', $document->file_size));
        $result = app(CertificatePrints::class)->printAll($this->admin, now('Asia/Manila'));
        $this->assertSame([1, 0], [$result['printed'], $result['left']]);
        $this->assertStringStartsWith('Request #'.$bad->id.':', $result['problems'][0]);
        $this->assertSame([[$bad->id], [$good->id], []], $this->lists());
    }

    // 3. Confirmation

    public function test_the_day_before_reminder_asks_a_resident_who_booked_early(): void
    {
        $service = $this->service();
        $early = $this->booking($service, date: '2026-12-11');
        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00:00', 'Asia/Manila'));
        $late = $this->booking($service, date: '2026-12-11', owner: $this->resident('Late Booker'), bookedAt: CarbonImmutable::now('UTC'));
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));

        $notice = $early->user->notifications()->sole();
        $this->assertTrue((bool) $notice->important);
        $this->assertStringEndsWith('Will you come?', $notice->data['message']);
        $this->signedIn($early->user)->get(route('resident.home'))->assertOk()->assertSee('data-important-notice', false)
            ->assertSee('I\'ll be there', false)->assertSee('I can\'t make it', false);
        $mail = Mail::queued(BrandedEmail::class, fn (BrandedEmail $mail) => $mail->hasTo($early->user->email))->sole()->render();
        $this->assertStringContainsString('be there', $mail);
        $this->assertStringContainsString('make it', $mail);

        $this->assertStringNotContainsString('Will you come?', $late->user->notifications()->sole()->data['message']);
        $this->signedIn($late->user)->get(route('resident.reservations.show', $late))->assertSee('Confirmed — recent booking')->assertDontSee('name="coming"', false);
        $this->answer($late, 1)->assertSessionHasErrors('pickup');

        $this->answer($early, 1)->assertSessionHasNoErrors()->assertRedirect(route('resident.reservations.show', $early).'#pickup-plan');
        $this->assertSame(PickupResponse::Confirmed, $early->fresh()->pickup_response);
        $this->assertNotNull($early->fresh()->pickup_responded_at);
        $this->get(route('resident.home'))->assertDontSee('data-important-notice', false);
        $this->assertSame([[$early->id, $late->id], [], []], $this->lists('2026-12-11'));
    }

    public function test_the_answer_can_change_until_the_booking_cutoff_and_belongs_to_the_owner(): void
    {
        $reservation = $this->booking($this->service(), date: '2026-12-11');
        $until = app(PickupPlans::class)->answersUntil($reservation);
        $this->signedIn($this->resident('Stranger'))->post(route('resident.reservations.pickup.answer', $reservation), ['coming' => 1])->assertNotFound();
        $this->answer($reservation, 0)->assertSessionHasNoErrors();
        $this->answer($reservation, 1)->assertSessionHasNoErrors();
        $this->assertSame(PickupResponse::Confirmed, $reservation->fresh()->pickup_response);
        $this->travelTo($until->addSecond());
        $this->answer($reservation, 0)->assertSessionHasErrors('pickup');
        $this->assertSame(PickupResponse::Confirmed, $reservation->fresh()->pickup_response);
    }

    public function test_cannot_make_it_keeps_the_request_and_offers_three_choices(): void
    {
        $service = $this->service();
        $reservation = $this->booking($service, date: '2026-12-11');
        foreach (['2026-12-14', '2026-12-15', '2026-12-24', '2026-12-26'] as $date) {
            $this->slot($date);
        }
        $this->signedIn($this->admin)->saveReviewedClosure(['type' => 'dates', 'start_date' => '2026-12-15', 'reason' => 'Town fiesta'])->assertSessionHasNoErrors();

        $this->answer($reservation, 0)->assertSessionHasNoErrors();
        $this->assertSame('ready_for_pickup', $reservation->fresh()->status->value);
        $this->assertStringContainsString('The request is not cancelled.', $this->admin->notifications()->where('type', PickupPlans::ADMIN_TYPE)->sole()->data['message']);
        $this->signedIn($reservation->user)->get(route('resident.reservations.show', $reservation))->assertOk()
            ->assertSee('I\'ll pick it up on another day', false)->assertSee('Cancel my request')->assertSee('Message the office')
            ->assertSee('value="2026-12-14"', false)->assertSee('value="2026-12-24"', false)
            ->assertDontSee('value="2026-12-15"', false)->assertDontSee('value="2026-12-26"', false);
        $this->assertSame([[], [], [$reservation->id]], $this->lists('2026-12-11'));

        $this->chooseDay($reservation, '2026-12-15')->assertSessionHasErrors('pickup');
        $this->chooseDay($reservation, '2026-12-26')->assertSessionHasErrors('pickup');
        $slots = DB::table('schedules')->orderBy('id')->get(['id', 'capacity', 'is_active'])->toArray();
        $this->chooseDay($reservation, '2026-12-14')->assertSessionHasNoErrors();

        // A note for the office: the session, its capacity and the booking stay as they were.
        $fresh = $reservation->fresh();
        $this->assertSame([$reservation->schedule_id, '2026-12-11', '2026-12-14'], [$fresh->schedule_id, $fresh->appointment_date->toDateString(), $fresh->pickup_date->toDateString()]);
        $this->assertEquals($slots, DB::table('schedules')->orderBy('id')->get(['id', 'capacity', 'is_active'])->toArray());
        $this->assertSame([[], [], []], $this->lists('2026-12-11'));
        $this->assertSame([[$reservation->id], [], []], $this->lists('2026-12-14'));
        $this->signedIn($this->admin)->get(route('admin.reservations.show', $reservation))->assertSee('Will pick up on December 14, 2026 (changed from December 11, 2026)');
        $this->assertSame(1, AuditLog::where('action', ActivityEvents::PICKUP_DAY_CHANGED)->where('target_id', $reservation->id)->count());

        // One change only.
        $this->chooseDay($reservation, '2026-12-24')->assertSessionHasErrors('pickup');
        $this->answer($reservation, 1)->assertSessionHasErrors('pickup');

        // Reminder the day before the new day, not before the old one.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00:00', 'Asia/Manila'));
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->assertSame(0, $reservation->user->notifications()->count());
        $this->travelTo(CarbonImmutable::parse('2026-12-13 18:00:00', 'Asia/Manila'));
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->assertStringStartsWith('Reminder: you will pick up your Barangay Clearance tomorrow, December 14, 2026.', $reservation->user->notifications()->sole()->data['message']);

        // Not late, and not "missed", before the new day is over.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00:00', 'Asia/Manila'));
        $this->markMissed($reservation)->assertSessionHasErrors('followup');
        $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00:00', 'Asia/Manila'));
        $this->markMissed($reservation)->assertSessionHasNoErrors();
    }

    public function test_a_chosen_day_that_the_office_closes_can_be_chosen_again(): void
    {
        $reservation = $this->booking($this->service(), date: '2026-12-11');
        $this->slot('2026-12-14');
        $this->slot('2026-12-16');
        $this->answer($reservation, 0);
        $this->chooseDay($reservation, '2026-12-14')->assertSessionHasNoErrors();
        $this->signedIn($this->admin)->saveReviewedClosure(['type' => 'dates', 'start_date' => '2026-12-14', 'reason' => 'Typhoon signal no. 3 in Nasugbu'])->assertSessionHasNoErrors();

        $this->assertSame([PickupResponse::DayClosed, 'ready_for_pickup'], [$reservation->fresh()->pickup_response, $reservation->fresh()->status->value]);
        $this->assertSame(1, $reservation->user->notifications()->where('type', PickupPlans::DAY_CLOSED_TYPE)->count());
        $this->assertSame([[], [], [$reservation->id]], $this->lists('2026-12-14'));
        $this->chooseDay($reservation, '2026-12-16')->assertSessionHasNoErrors();
        $this->assertSame([[$reservation->id], [], []], $this->lists('2026-12-16'));
    }

    // 4. Missed, pay first, reopen

    public function test_mark_as_missed_voids_the_printed_certificate_and_tells_the_resident(): void
    {
        $reservation = $this->booking($this->service());
        $this->printNow($reservation);
        $document = $reservation->fresh()->document;
        // The day passes: still printed and waiting, because a late pickup is fine.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Manila'));
        $this->assertNotNull($reservation->fresh()->document);
        $this->signedIn($this->admin)->get(route('admin.reservations.show', $reservation))->assertSee('Printed');

        $this->markMissed($reservation)->assertSessionHasNoErrors();
        $this->assertNull($reservation->fresh()->document);
        $void = $document->fresh();
        $this->assertSame([$this->admin->id, 'Missed pickup'], [$void->voided_by, $void->void_reason]);
        $this->assertTrue(Storage::disk('local')->exists($void->stored_path), 'The file stays on record.');
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Void — not released')->assertSee(CertificatePrints::DESTROY_COPY);
        $this->assertTrue((bool) $reservation->user->notifications()->where('type', 'resident.request_cancelled')->sole()->important);
        Mail::assertQueued(BrandedEmail::class, fn (BrandedEmail $mail) => $mail->hasTo($reservation->user->email));
        $this->get(route('admin.users.show', $reservation->user))->assertOk()->assertSeeInOrder(['Missed pickups', '1'])->assertSee('Pay first before printing');
    }

    public function test_pay_first_switch_is_audited_and_explained_to_the_resident(): void
    {
        $reservation = $this->booking($this->service(fee: '50.00'));
        $resident = $reservation->user;
        $change = fn (array $data) => $this->signedIn($this->admin)->patch(route('admin.users.pay-first', $resident), $data);
        $change(['pay_first' => 1, 'pay_first_note' => 'Missed two pickups.'])->assertSessionHasNoErrors();
        $change(['pay_first' => 1, 'pay_first_note' => 'Missed two pickups.']);
        $this->assertTrue($resident->fresh()->pay_first_before_printing);
        $log = AuditLog::where('action', ActivityEvents::PAY_FIRST_CHANGED)->sole();
        $this->assertSame([$this->admin->id, false, true], [$log->user_id, $log->old_values['pay_first'], $log->new_values['pay_first']]);
        $this->get(route('admin.activity-log.index'))->assertOk()->assertSee('Pay first before printing');

        $text = 'Please pay at the barangay hall first; your document will be printed after payment.';
        $this->signedIn($resident->fresh())->get(route('resident.reservations.show', $reservation))->assertSee($text)->assertDontSee('Missed two pickups.');
        $change(['pay_first' => 0])->assertSessionHasNoErrors();
        $this->signedIn($resident->fresh())->get(route('resident.reservations.show', $reservation))->assertDontSee($text);
        $this->signedIn($this->admin)->patch(route('admin.users.pay-first', $this->admin), ['pay_first' => 1])->assertNotFound();
    }

    public function test_reopen_brings_a_missed_request_back(): void
    {
        $reservation = $this->booking($this->service());
        $this->printNow($reservation);
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Manila'));
        $this->markMissed($reservation)->assertSessionHasNoErrors();
        $slots = DB::table('schedules')->count();
        $payload = $reservation->qrTicket->encodedPayload();
        $this->postJson('/admin/qr-verification', ['payload' => $payload])->assertJsonPath('valid', false);
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Reopen request');
        $this->reopen($reservation, '')->assertSessionHasErrors('reopen_reason');
        $this->reopen($reservation)->assertSessionHasNoErrors();

        $this->assertSame(ReservationStatus::ReadyForPickup, $reservation->fresh()->status);
        $this->postJson('/admin/qr-verification', ['payload' => $payload])->assertJsonPath('valid', true);
        $notice = $reservation->user->notifications()->where('type', ReservationNotifications::RESIDENT_REOPENED)->sole();
        $this->assertTrue((bool) $notice->important);
        $this->assertStringContainsString('Your request was reopened. The office will prepare a new copy.', $notice->data['message']);
        $this->assertSame($slots, DB::table('schedules')->count());
        $this->signedIn($this->admin)->get(route('admin.activity-log.index'))->assertSee('Request reopened');
        // The conversation works again.
        $this->signedIn($reservation->user)->post(route('resident.reservations.messages.store', $reservation), ['body' => 'Thank you, I will come today.'])->assertSessionHasNoErrors();

        // A new certificate is needed; the voided one stays on record.
        $this->checkIn($reservation);
        $this->complete($reservation)->assertSessionHasErrors(['status' => GeneratedReservationDocuments::PRINT_REQUIRED]);
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [$reservation->voidedDocuments()->count(), ReservationDocument::count()]);
        $this->complete($reservation)->assertSessionHasNoErrors();
        $this->reopen($reservation)->assertSessionHasErrors('followup');
    }

    public function test_reopen_cannot_invite_a_resident_when_the_original_source_is_missing(): void
    {
        $record = $this->booking($this->service());
        $this->printNow($record)->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Manila'));
        $this->markMissed($record)->assertSessionHasNoErrors();
        Storage::disk('local')->delete($record->document_template_snapshot['source']['path']);
        $this->reopen($record)->assertSessionHasErrors('followup');
        $this->assertSame(ReservationStatus::Cancelled, $record->fresh()->status);
        $this->assertSame(1, $record->voidedDocuments()->count());
        $this->assertFalse($record->user->notifications()->where('type', ReservationNotifications::RESIDENT_REOPENED)->exists());
    }

    public function test_reopen_is_for_missed_requests_within_thirty_days(): void
    {
        $service = $this->service();
        $late = $this->booking($service);
        $cancelled = $this->booking($service, owner: $this->resident('Jose Rizal'));
        $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Manila'));
        $this->markMissed($late)->assertSessionHasNoErrors();
        DB::transaction(fn () => app(ReservationFollowups::class)->cancelForClosedDay($this->admin, $cancelled, 'Closed'));
        $this->reopen($cancelled)->assertSessionHasErrors('followup');
        $this->travel(30)->days();
        $this->travel(1)->minutes();
        $this->get(route('admin.reservations.show', $late))->assertDontSee('name="reopen_reason"', false);
        $this->reopen($late)->assertSessionHasErrors('followup');
        $this->assertSame(ReservationStatus::Cancelled, $late->fresh()->status);
        $this->signedIn($late->user)->post(route('admin.reservations.reopen.store', $late), ['reopen_reason' => 'Please let me in'])->assertForbidden();
    }

    public static function finalEnds(): array
    {
        return [['closed day'], ['closed without release'], ['cancelled as asked'], ['cancelled by office']];
    }

    #[DataProvider('finalEnds')]
    public function test_a_certificate_is_voided_when_the_request_finally_ends(string $end): void
    {
        $reservation = $this->booking($this->service(), 'approved', '2026-12-14');
        $this->printNow($reservation)->assertSessionHasNoErrors();
        match ($end) {
            'closed day' => $this->saveReviewedClosure(['type' => 'dates', 'start_date' => '2026-12-14', 'reason' => 'Typhoon signal no. 3 in Nasugbu'])->assertSessionHasNoErrors(),
            'closed without release' => $this->closeWithoutRelease($reservation),
            'cancelled as asked' => $this->cancelAsAsked($reservation),
            'cancelled by office' => app(ReservationFollowups::class)->officeCancel($this->admin, $reservation->id, 'A submitted requirement could not be verified.', 'approved'),
        };
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
        $this->assertNull($reservation->fresh()->document);
        $this->assertSame(1, $reservation->voidedDocuments()->count());
        $this->assertSame(1, AuditLog::where('action', ActivityEvents::CERTIFICATE_VOIDED)->where('target_id', $reservation->id)->count());
    }

    private function closeWithoutRelease(Reservation $reservation): void
    {
        app(ReservationTransitions::class)->apply($this->admin, $reservation->id, ReservationStatus::ReadyForPickup, 'approved');
        $this->checkIn($reservation);
        $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'Asia/Manila'));
        app(ReservationFollowups::class)->closeWithoutRelease($this->admin, $reservation->id, 'The resident left and did not return.', 'ready_for_pickup');
    }

    private function cancelAsAsked(Reservation $reservation): void
    {
        $followups = app(ReservationFollowups::class);
        $asked = $followups->requestCancellation($reservation->user, $reservation->id, 'I no longer need it');
        $followups->reviewCancellation($this->admin, $reservation->id, $asked->id, 'approved', 'Approved as you asked.', 'approved');
    }

    // 5. Reports

    public function test_missed_reopened_and_released_keep_every_report_correct(): void
    {
        $service = $this->service(fee: '50.00');
        $reservation = $this->booking($service);
        $moved = $this->booking($service, date: '2026-12-11', owner: $this->resident('Moved Day'));
        $this->slot('2026-12-18');
        $this->answer($moved, 0);
        $this->chooseDay($moved, '2026-12-18')->assertSessionHasNoErrors();
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->printNow($reservation)->assertSessionHasNoErrors(); // a reprint is not a second certificate
        // 12:30 AM on the 12th in Manila is still the 11th in UTC: the Manila day counts.
        $this->travelTo(CarbonImmutable::parse('2026-12-12 00:30:00', 'Asia/Manila'));
        $this->markMissed($reservation)->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00:00', 'Asia/Manila'));
        $this->reopen($reservation)->assertSessionHasNoErrors();
        $this->checkIn($reservation);
        $this->pay($reservation)->assertSessionHasNoErrors();
        $this->printNow($reservation)->assertSessionHasNoErrors();
        $this->complete($reservation)->assertSessionHasNoErrors();

        $events = fn (string $date) => array_filter($this->signedIn($this->admin)->get(route('admin.reports.reservations', ['period' => 'date', 'date' => $date]))
            ->assertOk()->viewData('report')['events']);
        $this->assertSame(['printed' => 1, 'day_changed' => 1], $events('2026-12-10'));
        $this->assertSame([], $events('2026-12-11'));
        $this->assertEquals(['missed' => 1, 'voided' => 1], $events('2026-12-12'));
        $this->assertEquals(['reopened' => 1, 'released' => 1, 'printed' => 1, 'payments' => 1], $events('2026-12-14'));

        $page = $this->get(route('admin.reports.reservations'))->assertOk()->assertSee('What happened in this period')
            ->assertSeeInOrder(['Missed pickups', 'Reopened', 'Voided printouts'])->assertViewHas('reportError', null);
        $report = $page->viewData('report');
        $this->assertSame([2, 1, 0], [$report['total'], $report['counts']['completed'], $report['counts']['cancelled']]);
        foreach (['collections', 'checkins', 'documents'] as $kind) {
            $this->get(route('admin.reports.'.$kind))->assertOk()->assertViewHas('reportError', null);
            $this->get(route('admin.reports.'.$kind.'.export'))->assertOk();
        }
        $this->get(route('admin.reports.reservations.export'))->assertOk();
        $this->artisan('smartbarangay:reporting-check')->assertSuccessful();
        // A void certificate is listed and marked, but it is not counted.
        $documents = $this->get(route('admin.reports.documents'))->viewData('report');
        $this->assertSame([1, 1], [$documents['count'], $documents['voided']]);
    }

    // Migration

    public function test_the_migration_allows_one_valid_certificate_and_rolls_back_cleanly(): void
    {
        $reservation = $this->booking($this->service());
        $document = app(GeneratedReservationDocuments::class)->ensure($reservation, $this->admin);
        $copy = $document->replicate(['valid_reservation_id']);
        $this->assertThrows(fn () => $copy->save());
        $document->forceFill(['voided_at' => now()])->save();
        $this->assertTrue($document->replicate(['valid_reservation_id'])->forceFill(['voided_at' => null])->save());
        $path = ['--path' => 'database/migrations/2026_12_17_000045_add_pickup_plans_and_certificate_voids.php', '--force' => true];
        $this->artisan('migrate:rollback', $path)->assertSuccessful();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('reservations', 'pickup_response'));
        $this->assertSame(2, DB::table('reservation_documents')->count(), 'A rollback never deletes certificate records.');
        $this->artisan('migrate', $path)->assertSuccessful();
        $this->assertSame(1, User::where('role', 'admin')->where('pay_first_before_printing', false)->count());
    }
}
