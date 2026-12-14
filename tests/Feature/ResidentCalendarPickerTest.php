<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\OfficeHour;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\Service;
use App\Models\User;
use App\Services\ScheduleAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 05: the resident "Choose your schedule" step as a calendar and session cards. */
class ResidentCalendarPickerTest extends TestCase
{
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
        // Thursday 2026-12-10, 10:00 Philippine time. Bookable months: December 2026 to February 2027 (window ends Feb 8).
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
        foreach ([OfficeHour::MORNING => ['08:00:00', '12:00:00'], OfficeHour::AFTERNOON => ['13:00:00', '17:00:00']] as $session => [$start, $end]) {
            (new OfficeHour)->forceFill(['weekday' => 1, 'session' => $session, 'start_time' => $start, 'end_time' => $end, 'capacity' => 20])->save();
        }
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function slot(string $date, string $start = '08:00', string $end = '12:00', int $capacity = 20, bool $active = true): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => $end.':00', 'capacity' => $capacity, 'is_active' => $active]);
    }

    private function book(Schedule $schedule, int $count = 1, ReservationStatus $status = ReservationStatus::Pending, string $name = 'Other Resident'): void
    {
        for ($i = 0; $i < $count; $i++) {
            $owner = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => $name]);
            $reservation = $owner->reservations()->make(['service_id' => $this->service->id, 'schedule_id' => $schedule->id, 'status' => $status]);
            $reservation->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => $schedule->date->toDateString(),
                'appointment_start_time' => $schedule->start_time, 'appointment_end_time' => $schedule->end_time])->save();
        }
    }

    private function closure(string $date, string $reason): void
    {
        (new ScheduleClosure)->forceFill(['type' => 'dates', 'start_date' => $date, 'end_date' => $date, 'reason' => $reason, 'created_by' => $this->admin->id])->save();
    }

    private function startWizard(): void
    {
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id])
            ->assertRedirect(route('resident.reservations.requirements'));
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])
            ->assertRedirect(route('resident.reservations.schedule'));
    }

    private function step(array $query = []): TestResponse
    {
        return $this->actingAs($this->resident)->get(route('resident.reservations.schedule', $query))->assertOk();
    }

    private function picker(array $query = []): array
    {
        return $this->step($query)->viewData('picker');
    }

    // Month and date parameters

    public static function months(): array
    {
        return [
            'default' => [[], '2026-12'],
            'valid' => [['month' => '2027-01'], '2027-01'],
            'last bookable month' => [['month' => '2027-02'], '2027-02'],
            'before the current month' => [['month' => '2026-11'], '2026-12'],
            'beyond the window' => [['month' => '2027-03'], '2026-12'],
            'invalid month' => [['month' => '2026-13'], '2026-12'],
            'not a month' => [['month' => 'next'], '2026-12'],
            'array' => [['month' => ['2027-01']], '2026-12'],
        ];
    }

    #[DataProvider('months')]
    public function test_month_parameter_falls_back_to_the_current_month(array $query, string $expected): void
    {
        $this->startWizard();
        $this->assertSame($expected, $this->picker($query)['month']->format('Y-m'));
    }

    public function test_prev_and_next_are_hidden_at_the_limits_and_a_date_outside_the_month_is_ignored(): void
    {
        $this->slot('2027-01-11');
        $this->startWizard();
        $december = $this->picker();
        $this->assertSame([null, '2027-01'], [$december['previous'], $december['next']]);
        $this->step()->assertDontSee('aria-label="Previous month"', false)->assertSee('aria-label="Next month"', false);
        $february = $this->picker(['month' => '2027-02']);
        $this->assertSame(['2027-01', null], [$february['previous'], $february['next']]);

        $january = $this->picker(['month' => '2027-01', 'date' => '2026-12-14']);
        $this->assertSame('2027-01-11', $january['selected']['key']);
        $this->assertSame('2027-01-11', $this->picker(['month' => '2027-01', 'date' => '2027-02-30'])['selected']['key']);
    }

    // Grid

    public function test_grid_statuses_links_closed_reason_monday_first_and_today(): void
    {
        $this->slot('2026-12-14');
        $this->book($this->slot('2026-12-15', capacity: 5), 4);
        $this->book($this->slot('2026-12-16', capacity: 1));
        $this->slot('2026-12-17');
        $this->closure('2026-12-17', 'Barangay Day');
        $this->slot('2026-12-09');
        $this->startWizard();

        $picker = $this->picker();
        $cells = collect($picker['weeks'])->flatten(1)->filter()->keyBy('key');
        $this->assertNull($picker['weeks'][0][0], 'December 1, 2026 is a Tuesday, so Monday is blank');
        $this->assertSame('2026-12-01', $picker['weeks'][0][1]['key']);
        $this->assertSame(['Past', 'Available', 'Few left', 'Full', 'Closed', 'No sessions'],
            [$cells['2026-12-09']['label'], $cells['2026-12-14']['label'], $cells['2026-12-15']['label'], $cells['2026-12-16']['label'],
                $cells['2026-12-17']['label'], $cells['2026-12-18']['label']]);
        $this->assertSame(['2026-12-14', '2026-12-15'], $cells->where('bookable', true)->keys()->all());
        $this->assertTrue($cells['2026-12-10']['today']);
        $this->assertSame('Not open yet', collect($this->picker(['month' => '2027-02'])['weeks'])->flatten(1)->filter()->keyBy('key')['2027-02-09']['label']);

        $html = $this->step()->assertSee('Barangay Day')
            ->assertSee('aria-label="Monday, December 14, 2026: Available, selected"', false)
            ->assertSee('Thursday, December 17, 2026: Closed, Barangay Day')
            ->assertSee('Thursday, December 10, 2026: No sessions, today')
            ->assertSee('rc-day is-no_slots is-today', false)->getContent();
        preg_match_all('/href="[^"]*date=(\d{4}-\d{2}-\d{2})#sessions"/', $html, $links);
        $this->assertSame(['2026-12-14', '2026-12-15'], array_values(array_unique($links[1])));
    }

    // Selected date and empty states

    public function test_default_selected_date_is_the_draft_date_then_the_first_open_date(): void
    {
        $this->slot('2026-12-14');
        $chosen = $this->slot('2026-12-21', '13:00', '17:00');
        $this->startWizard();
        $this->assertSame('2026-12-14', $this->picker()['selected']['key']);

        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $chosen->id])->assertRedirect(route('resident.reservations.confirm'));
        $picker = $this->picker();
        $this->assertSame('2026-12-21', $picker['selected']['key']);
        $this->assertTrue($picker['sessions'][0]['chosen']);
        $this->step()->assertSee('id="schedule-'.$chosen->id.'" type="radio" name="schedule_id" value="'.$chosen->id.'" class="rv-option-input" checked', false);
    }

    public function test_empty_notes(): void
    {
        $this->startWizard();
        $this->step()->assertSee('No schedules are open yet. Please check again later.')->assertDontSee('data-rc-session', false);
        $this->assertNull($this->picker()['selected']);

        $this->slot('2027-01-11');
        $this->step()->assertSee('No open dates this month. Try next month.')->assertSee('See January');
        $this->assertSame('2027-01-11', $this->picker(['month' => '2027-01'])['selected']['key']);
    }

    // Session cards

    public function test_session_cards_show_labels_places_and_disable_full_or_started_ones(): void
    {
        $morning = $this->slot('2026-12-14');
        $afternoon = $this->slot('2026-12-14', '13:00', '17:00', 3);
        $odd = $this->slot('2026-12-14', '09:30', '10:30', 1);
        $this->book($afternoon, 2);
        $this->book($odd);
        $started = $this->slot('2026-12-10', '08:00', '12:00');
        $later = $this->slot('2026-12-10', '13:00', '17:00');
        $this->startWizard();

        $this->step(['date' => '2026-12-14'])
            ->assertSee('action="'.route('resident.reservations.schedule.select').'"', false)
            ->assertSeeInOrder(['Morning', '8:00 AM – 12:00 PM', '20 places left', '9:30 AM – 10:30 AM', 'Full', 'Afternoon', '1:00 PM – 5:00 PM', 'Few left · 1 place left'])
            ->assertSee('id="schedule-'.$odd->id.'" type="radio" name="schedule_id" value="'.$odd->id.'" class="rv-option-input"  disabled', false)
            ->assertSee('type="submit">Continue', false);
        $cards = collect($this->picker(['date' => '2026-12-14'])['sessions'])->keyBy('id');
        $this->assertSame(['Morning, 8:00 AM – 12:00 PM', '9:30 AM – 10:30 AM'], [$cards[$morning->id]['label'], $cards[$odd->id]['label']]);
        $this->assertNull($cards[$odd->id]['session']);

        $this->step(['date' => '2026-12-10'])->assertSee('Already started')
            ->assertSee('id="schedule-'.$started->id.'" type="radio" name="schedule_id" value="'.$started->id.'" class="rv-option-input"  disabled', false)
            ->assertDontSee('id="schedule-'.$later->id.'" type="radio" name="schedule_id" value="'.$later->id.'" class="rv-option-input"  disabled', false);
    }

    public function test_a_selected_day_that_cannot_be_booked_explains_why(): void
    {
        $this->slot('2026-12-17');
        $this->closure('2026-12-17', 'Barangay Day');
        $this->book($this->slot('2026-12-16', capacity: 1));
        $this->startWizard();
        $this->step(['date' => '2026-12-17'])->assertSee('The office is closed on this day: Barangay Day.')->assertDontSee('data-rc-session', false);
        $this->step(['date' => '2026-12-16'])->assertSee('This day is full. Please choose another day.')->assertDontSee('type="submit">Continue', false);
        $this->step(['date' => '2026-12-18'])->assertSee('There are no sessions on this day.');
    }

    // Stale choices

    public function test_stale_choices_get_the_existing_messages_and_return_to_their_month(): void
    {
        $full = $this->slot('2027-01-11', capacity: 1);
        $closed = $this->slot('2027-01-12');
        $inactive = $this->slot('2027-01-13');
        $started = $this->slot('2026-12-10', '08:00', '12:00');
        $beyond = $this->slot('2027-02-09');
        $this->startWizard();
        $this->step(['month' => '2027-01']);

        $this->book($full);
        $this->closure('2027-01-12', 'Fiesta');
        $inactive->update(['is_active' => false]);
        $select = fn (Schedule $slot) => $this->from(route('resident.reservations.schedule', ['month' => '2027-01']))
            ->post(route('resident.reservations.schedule.select'), ['schedule_id' => $slot->id]);

        $select($full)->assertRedirect(route('resident.reservations.schedule'))
            ->assertSessionHasErrors(['reservation' => 'This schedule has just reached full capacity. Please choose another available schedule.']);
        $this->assertSame('2027-01', $this->picker()['month']->format('Y-m'));
        $select($closed)->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => ScheduleAvailability::CLOSED_MESSAGE]);
        $this->assertSame('2027-01', $this->picker()['month']->format('Y-m'));
        $select($inactive)->assertRedirect(route('resident.reservations.schedule', ['month' => '2027-01']))->assertSessionHasErrors('schedule_id');
        $select($started)->assertRedirect(route('resident.reservations.schedule'))
            ->assertSessionHasErrors(['reservation' => 'This schedule has already started. Please choose a future schedule.']);
        $this->assertSame('2026-12', $this->picker()['month']->format('Y-m'));
        $select($beyond)->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => ScheduleAvailability::NOT_OPEN_MESSAGE]);
        $this->assertSame('2027-02', $this->picker()['month']->format('Y-m'));
        $this->assertSame(1, Reservation::count());
        $this->assertNull(session('reservation_wizard.schedule_id'));
    }

    public function test_a_slot_that_fills_before_confirming_returns_to_its_month(): void
    {
        $slot = $this->slot('2027-01-11', capacity: 1);
        $this->startWizard();
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $slot->id])->assertRedirect(route('resident.reservations.confirm'));
        $token = session('reservation_wizard.confirmation_token');
        $this->book($slot);

        $this->post(route('resident.reservations.store'), ['confirmation_token' => $token])->assertRedirect(route('resident.reservations.schedule'))
            ->assertSessionHasErrors(['reservation' => 'This schedule has just reached full capacity. Please choose another available schedule.']);
        // The failed slot is dropped from the draft, so no day is preselected; the calendar stays on January.
        $picker = $this->picker();
        $cells = collect($picker['weeks'])->flatten(1)->filter()->keyBy('key');
        $this->assertSame(['2027-01', 'Full'], [$picker['month']->format('Y-m'), $cells['2027-01-11']['label']]);
        $this->assertNull(session('reservation_wizard.schedule_id'));
        $this->assertSame(1, Reservation::count());
    }

    // Full flow and privacy

    public function test_choosing_a_day_and_session_creates_the_request_as_before(): void
    {
        $this->slot('2026-12-14');
        $afternoon = $this->slot('2026-12-14', '13:00', '17:00');
        $this->startWizard();
        $this->step(['month' => '2026-12', 'date' => '2026-12-14'])->assertSee('Afternoon');
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $afternoon->id])->assertRedirect(route('resident.reservations.confirm'));
        $this->get(route('resident.reservations.confirm'))->assertOk()->assertSee('Afternoon · 1:00 PM – 5:00 PM');
        $this->post(route('resident.reservations.store'), ['confirmation_token' => session('reservation_wizard.confirmation_token')])
            ->assertRedirect(route('resident.home'))->assertSessionHas('status', 'Reservation submitted successfully. Your request is Pending.');

        $reservation = Reservation::sole();
        $this->assertSame([$this->resident->id, $afternoon->id, ReservationStatus::Pending, '0.00', '2026-12-14', '13:00:00', '17:00:00'],
            [$reservation->user_id, $reservation->schedule_id, $reservation->status, $reservation->fee_snapshot,
                $reservation->appointment_date->toDateString(), $reservation->appointment_start_time, $reservation->appointment_end_time]);
        $this->assertNull($reservation->qrTicket, 'QR is issued on approval, not on submission');
        $this->assertSame(1, $this->resident->notifications()->count());
        $this->assertNull(session('reservation_wizard'));
    }

    public function test_the_page_never_shows_other_residents_request_ids_or_capacity(): void
    {
        $slot = $this->slot('2026-12-14', capacity: 473);
        $this->book($slot, 1, ReservationStatus::Approved, 'Hidden Neighbor Name');
        $other = Reservation::sole();
        $other->forceFill(['id' => 98765])->save();
        $this->startWizard();
        $html = $this->step(['date' => '2026-12-14'])->assertSee('472 places left')->getContent();
        foreach (['Hidden Neighbor Name', '98765', '473', 'capacity', 'user_id'] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
    }

    // Query budget and Philippine time

    public function test_query_count_does_not_grow_with_slots_or_bookings(): void
    {
        $this->slot('2026-12-14');
        // A closure adds one fixed open-days lookup, so one exists in both runs.
        $this->closure('2026-12-24', 'Christmas Eve');
        $this->startWizard();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->step(['date' => '2026-12-14']);
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };
        $small = $count();
        foreach (range(15, 31) as $day) {
            foreach (['08:00', '13:00'] as $start) {
                $this->book($this->slot('2026-12-'.$day, $start, $start === '08:00' ? '12:00' : '17:00'), 2);
            }
        }
        $this->book($this->slot('2026-12-14', '13:00', '17:00'), 3);
        $this->closure('2026-12-25', 'Christmas Day');
        $this->assertSame($small, $count());
    }

    public function test_months_and_today_follow_manila_time_with_a_utc_app_timezone(): void
    {
        // This test moves the clock far ahead in one session; idle sign-out is covered by AccountSecurityTest.
        config(['accounts.idle_minutes' => 100000]);
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        try {
            $this->slot('2027-01-04');
            // 23:30 on Dec 31 in Manila (15:30 UTC): still December.
            $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'Asia/Manila'));
            $this->startWizard();
            $picker = $this->picker();
            $this->assertSame(['2026-12', null], [$picker['month']->format('Y-m'), $picker['previous']]);
            $this->assertTrue(collect($picker['weeks'])->flatten(1)->filter()->keyBy('key')['2026-12-31']['today']);

            // 00:10 on Jan 1 in Manila is still Dec 31 in UTC: the calendar moves to January and December is no longer offered.
            $this->travelTo(CarbonImmutable::parse('2027-01-01 00:10:00', 'Asia/Manila'));
            $picker = $this->picker(['month' => '2026-12']);
            $this->assertSame(['2027-01', null, '2027-01-04'], [$picker['month']->format('Y-m'), $picker['previous'], $picker['selected']['key']]);
            $this->assertTrue(collect($picker['weeks'])->flatten(1)->filter()->keyBy('key')['2027-01-01']['today']);
        } finally {
            date_default_timezone_set(config('app.timezone'));
        }
    }
}
