<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\ScheduleAvailability;
use App\Services\ScheduleCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Prompt 04: the admin calendar page, its day panel and actions, and the "needs action" list. */
class AdminCalendarTest extends TestCase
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
        // Thursday 2026-12-10, 10:00 Philippine time. The booking window ends on 2027-02-08.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->resident = $this->resident('Maria Santos');
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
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

    private function slot(string $date, string $start = '09:00', int $capacity = 5, bool $active = true): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => sprintf('%02d:%s:00', (int) $start + 1, substr($start, 3)),
            'capacity' => $capacity, 'is_active' => $active]);
    }

    private function booking(Schedule $schedule, ReservationStatus $status = ReservationStatus::Pending, ?User $owner = null, ?Service $service = null): Reservation
    {
        $reservation = ($owner ?? $this->resident)->reservations()->make(['service_id' => ($service ?? $this->service)->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => $schedule->date->toDateString(),
            'appointment_start_time' => $schedule->start_time, 'appointment_end_time' => $schedule->end_time])->save();

        return $reservation;
    }

    private function bookMany(Schedule $schedule, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->booking($schedule);
        }
    }

    private function closure(string $start, ?string $end = null, string $reason = 'Barangay holiday', ?array $weekdays = null): ScheduleClosure
    {
        $closure = new ScheduleClosure;
        $closure->forceFill(['type' => $weekdays ? ScheduleClosure::TYPE_WEEKLY : ScheduleClosure::TYPE_DATES, 'start_date' => $start,
            'end_date' => $weekdays ? $end : ($end ?? $start), 'weekdays' => $weekdays, 'reason' => $reason, 'created_by' => $this->admin->id])->save();

        return $closure;
    }

    private function calendar(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('admin.schedules.calendar', $query));
    }

    /** @return list<string> */
    private function cells(TestResponse $response, string $attribute): array
    {
        preg_match_all('/data-cal-'.$attribute.'="([0-9-]+)"/', $response->getContent(), $matches);

        return $matches[1];
    }

    // Access and parameters

    public function test_page_is_admin_only(): void
    {
        $this->get(route('admin.schedules.calendar'))->assertRedirect(route('login'));
        $this->actingAs($this->resident)->get(route('admin.schedules.calendar'))->assertForbidden();
        $this->calendar()->assertOk()->assertViewIs('admin.schedules.calendar')->assertSee('December 2026');
    }

    public function test_month_parameter_defaults_and_falls_back_without_an_error_page(): void
    {
        $this->calendar()->assertOk()->assertViewHas('month', fn ($month) => $month->format('Y-m') === '2026-12')
            ->assertViewHas('day', fn ($day) => $day['key'] === '2026-12-10');
        $this->calendar(['month' => '2027-03'])->assertOk()->assertSee('March 2027')->assertViewHas('day', null);
        foreach (['2027-13', '2027-3', 'abc', '2028-12x', '2029-01', '2024-11'] as $value) {
            $this->calendar(['month' => $value])->assertOk()->assertViewHas('month', fn ($month) => $month->format('Y-m') === '2026-12');
        }
        $this->calendar(['month' => ['2027-01']])->assertOk()->assertViewHas('month', fn ($month) => $month->format('Y-m') === '2026-12');
        // Exactly 24 months away is still shown; Prev disappears at the edge.
        $this->calendar(['month' => '2028-12'])->assertOk()->assertSee('December 2028')->assertViewHas('nextMonth', null)->assertViewHas('previousMonth', '2028-11');
    }

    public function test_date_parameter_outside_the_month_is_ignored(): void
    {
        $this->calendar(['month' => '2027-01', 'date' => '2027-01-15'])->assertViewHas('day', fn ($day) => $day['key'] === '2027-01-15');
        $this->calendar(['month' => '2027-01', 'date' => '2027-02-01'])->assertViewHas('day', null)->assertSee('No day selected');
        $this->calendar(['month' => '2027-02', 'date' => '2027-02-30'])->assertViewHas('day', null);
        $this->calendar(['date' => '2027-01-15'])->assertViewHas('day', fn ($day) => $day['key'] === '2026-12-10');
    }

    public function test_grid_is_monday_first_with_muted_days_outside_the_month(): void
    {
        $december = $this->calendar();
        $this->assertSame(['2026-11-30'], array_slice($this->cells($december, 'outside'), 0, 1));
        $days = $this->cells($december, 'day');
        $this->assertCount(31, $days);
        $this->assertSame('2026-12-01', $days[0]);
        $this->assertCount(35, $december->viewData('weeks')[0] ? array_merge(...$december->viewData('weeks')) : []);

        // November 2026 starts on a Sunday: six muted days lead the first week.
        $november = $this->calendar(['month' => '2026-11']);
        $this->assertSame(['2026-10-26', '2026-10-27', '2026-10-28', '2026-10-29', '2026-10-30', '2026-10-31'], array_slice($this->cells($november, 'outside'), 0, 6));
        $this->assertCount(6, $november->viewData('weeks'));

        // February in a leap year.
        $february = $this->calendar(['month' => '2028-02']);
        $this->assertCount(29, $this->cells($february, 'day'));
        $this->assertSame('2028-02-29', last($this->cells($february, 'day')));
        $this->assertSame('2028-01-31', $this->cells($february, 'outside')[0]);
        $this->assertTrue(collect($february->viewData('weeks'))->every(fn ($week) => count($week) === 7 && $week[0]['date']->isMonday()));
    }

    public function test_grid_counts_and_every_status_label(): void
    {
        $available = $this->slot('2026-12-14', '09:00', 20);
        $this->bookMany($available, 7);
        $this->slot('2026-12-14', '10:00', 20, false);
        $few = $this->slot('2026-12-15', '09:00', 5);
        $this->bookMany($few, 4);
        $full = $this->slot('2026-12-16', '09:00', 2);
        $this->bookMany($full, 2);
        $this->booking($full, ReservationStatus::Cancelled);
        $closed = $this->slot('2026-12-24', '09:00', 10);
        $this->bookMany($closed, 2);
        $this->closure('2026-12-24', null, 'Christmas Eve');
        $inactive = $this->slot('2026-12-17', '09:00', 10, false);
        $this->booking($inactive);
        $this->slot('2026-12-09', '09:00', 10);

        $response = $this->calendar()->assertOk();
        $days = $response->viewData('monthDays');
        $this->assertEquals(['booked' => 7, 'places' => 20, 'slots' => 1, 'label' => 'Available'], array_intersect_key($days['2026-12-14'], array_flip(['booked', 'places', 'slots', 'label'])));
        $this->assertSame('Few left', $days['2026-12-15']['label']);
        $this->assertSame(['Full', 2], [$days['2026-12-16']['label'], $days['2026-12-16']['booked']]);
        $this->assertSame(['Closed', 'Christmas Eve', 2], [$days['2026-12-24']['label'], $days['2026-12-24']['reason'], $days['2026-12-24']['needsAction']]);
        $this->assertSame(['No sessions', 1], [$days['2026-12-17']['label'], $days['2026-12-17']['needsAction']]);
        $this->assertSame('Past', $days['2026-12-09']['label']);
        $this->assertSame('No sessions', $days['2026-12-18']['label']);
        $this->assertSame(0, $days['2026-12-14']['needsAction']);
        $totals = collect($days);
        $this->assertSame([$totals->sum('bookings'), $totals->whereNotNull('reason')->count()],
            [$response->viewData('cal')->monthStats()[0]['value'], $response->viewData('cal')->monthStats()[3]['value']]);
        $response->assertSee('7/20 booked')->assertSee('1 session')->assertSee('Closed · Christmas Eve')->assertSee('2 need action')->assertSee('1 need action')
            ->assertSee('aria-label="Monday, December 14, 2026: Available, 7 of 20 places booked, 1 session"', false)
            ->assertSee('aria-label="Thursday, December 24, 2026: Closed · Christmas Eve, 2 of 10 places booked, 1 session, 2 need action"', false)
            ->assertSee('aria-label="Thursday, December 10, 2026: No sessions, today"', false);

        $this->slot('2027-02-09', '09:00', 10);
        $this->calendar(['month' => '2027-02'])->assertViewHas('monthDays', fn ($days) => $days['2027-02-09']['label'] === 'Not open yet'
            && $days['2027-02-08']['label'] === 'No sessions');
    }

    // Day panel

    public function test_day_panel_lists_booked_residents_and_other_requests(): void
    {
        $slot = $this->slot('2026-12-14', '09:00', 10);
        $first = $this->booking($slot, ReservationStatus::Approved);
        $second = $this->booking($slot, ReservationStatus::UnderReview, $this->resident('Jose Rizal'), Service::create(['name' => 'Indigency Certificate', 'fee_amount' => '0.00', 'is_active' => true]));
        $done = $this->booking($slot, ReservationStatus::Completed, $this->resident('Andres Bonifacio'));
        $cancelled = $this->booking($slot, ReservationStatus::Cancelled);

        $response = $this->calendar(['date' => '2026-12-14'])->assertOk()
            ->assertSee('Monday, December 14, 2026')->assertSee('Maria Santos')->assertSee('Jose Rizal')
            ->assertSee('Barangay Clearance')->assertSee('Indigency Certificate')->assertSee('#'.$first->id)->assertSee('#'.$second->id)
            ->assertSee('href="'.route('admin.reservations.show', $first).'"', false)
            ->assertSee('2/10 booked · 8 left', false)
            ->assertSee('Other requests (2)')->assertSee('href="'.route('admin.reservations.show', $done).'"', false)
            ->assertSee('href="'.route('admin.reservations.show', $cancelled).'"', false);
        $this->assertSame([$first->id, $second->id], collect($response->viewData('daySlots')[0]['booked'])->pluck('id')->all());
        $this->assertSame(2, $response->viewData('day')['booked']);
        $response->assertSee('data-day-actions', false)->assertSee('2 active bookings. Unless already paid or checked in, they will be cancelled and the residents will read this reason (at least 10 characters).');
    }

    public function test_past_day_is_view_only(): void
    {
        $slot = $this->slot('2026-12-09', '09:00', 10);
        $this->booking($slot, ReservationStatus::Completed);
        $this->calendar(['date' => '2026-12-09'])->assertOk()->assertSee('data-day-readonly', false)->assertSee('Past days are view-only')
            ->assertDontSee('data-day-actions', false)->assertDontSee('data-day-close', false)->assertDontSee('data-day-open-sessions', false)->assertDontSee('data-day-capacity', false)
            ->assertDontSee(route('admin.schedules.status', $slot), false)->assertSee('Other requests (1)');
    }

    // Actions

    public function test_nav_opens_the_calendar(): void
    {
        $this->calendar()->assertSee('href="'.route('admin.schedules.calendar').'"', false)
            ->assertSee('data-office-hours', false)->assertSee('data-closed-days', false)->assertSee('data-closure-list', false);
        $this->assertSame('admin.schedules.calendar', collect(config('navigation.admin'))->flatten(1)->firstWhere('label', 'Schedules')['route']);
    }

    // Today's sessions

    private function sameDay(string $value): void
    {
        BarangaySetting::unguarded(fn () => BarangaySetting::updateOrCreate(['key' => BarangaySetting::SAME_DAY_BOOKING], ['value' => $value]));
    }

    /** @return list<string> */
    private function states(string $date): array
    {
        return array_map(fn (array $row) => $row['state']->label(), $this->calendar(['date' => $date])->viewData('daySlots'));
    }

    public function test_todays_sessions_say_in_progress_ended_or_off(): void
    {
        // 10:00 now: ended 8-9, in progress 10-11, upcoming 1-2 PM, and one an admin turned off.
        $this->slot('2026-12-10', '08:00');
        $running = $this->slot('2026-12-10', '10:00');
        $this->booking($running);
        $afternoon = $this->slot('2026-12-10', '13:00');
        $off = $this->slot('2026-12-10', '15:00', 5, false);
        $this->assertSame(['Ended', 'In progress', 'On', 'Off'], $this->states('2026-12-10'));
        $page = $this->calendar(['date' => '2026-12-10'])->assertSee('1 open · 1 in progress · 1 ended · 1 off')
            ->assertSee('Booking for today closed at 8:00 AM.')->assertSee('Booking for today closed at 10:00 AM.')->assertDontSee('closed at 1:00 PM');
        // Only sessions residents can still book (or that can be turned on again) are in the capacity editor.
        $this->assertSame([$afternoon->id, $off->id], array_map(fn (array $row) => $row['schedule']->id, $page->viewData('capacityRows')));
        $page->assertDontSee('name="capacities['.$running->id.']"', false)->assertDontSee('slot-lock-'.$running->id, false)->assertDontSee('Turn off 10:00 AM');

        $this->patch(route('admin.schedules.days.capacity', '2026-12-10'), ['capacities' => [$running->id => 9]])->assertSessionHasErrorsIn('dayCapacity', ['capacities.'.$running->id]);
        $this->assertSame(5, $running->fresh()->capacity);
    }

    public function test_the_same_day_rule_decides_when_a_session_stops_taking_bookings(): void
    {
        $running = $this->slot('2026-12-10', '10:00', 5);
        $running->update(['end_time' => '12:00:00']);
        $this->slot('2026-12-10', '13:00');
        // Residents can still book a running session until an hour before it ends.
        $this->sameDay('before_end:60');
        $this->assertSame(['In progress', 'On'], $this->states('2026-12-10'));
        $this->calendar(['date' => '2026-12-10'])->assertDontSee('data-booking-closed', false)->assertSee('name="capacities['.$running->id.']"', false);
        // Closed four hours before the start: not started, but no longer open.
        $this->sameDay('before_start:240');
        $this->assertSame(['In progress', 'Booking closed'], $this->states('2026-12-10'));
        $this->calendar(['date' => '2026-12-10'])->assertSee('Booking for today closed at 9:00 AM.')->assertSee('1 booking closed · 1 in progress')->assertDontSee('data-day-capacity', false);
    }

    public function test_past_and_closed_days_have_their_own_words(): void
    {
        $this->slot('2026-12-09');
        $this->slot('2026-12-14');
        $this->closure('2026-12-14');
        $this->assertSame(['Ended'], $this->states('2026-12-09'));
        $this->assertSame(['Day closed'], $this->states('2026-12-14'));
        $this->calendar(['date' => '2026-12-09'])->assertDontSee('data-booking-closed', false);
    }

    public function test_close_this_day_errors_stay_in_the_day_panel(): void
    {
        $this->from(route('admin.schedules.calendar', ['date' => '2026-12-14']))->actingAs($this->admin)
            ->post(route('admin.schedules.closures.store'), ['type' => 'dates', 'start_date' => '2026-12-14', 'reason' => '', 'day_panel' => '1', 'calendar_date' => '2026-12-14'])
            ->assertSessionHasErrors(['reason'], null, 'closeDay')->assertSessionDoesntHaveErrors(['reason'], null, 'closure');
        $this->assertSame(0, ScheduleClosure::count());
    }

    public function test_reopen_removes_a_single_day_closure(): void
    {
        $closure = $this->closure('2026-12-14', null, 'Holiday');
        $this->calendar(['date' => '2026-12-14'])->assertSee('data-day-reopen', false)->assertSee('Date closure: Dec 14, 2026')
            ->assertDontSee('data-day-open', false)->assertDontSee('data-day-range', false)->assertDontSee('data-day-close', false);
        $this->actingAs($this->admin)->delete(route('admin.schedules.closures.destroy', $closure), ['calendar_date' => '2026-12-14'])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel');
        $this->assertSame(0, ScheduleClosure::count());
        $this->calendar(['date' => '2026-12-14'])->assertSee('data-day-close', false);
    }

    public function test_weekly_closure_offers_open_this_day(): void
    {
        $this->closure('2026-12-10', null, 'Weekend', [0, 6]);
        $this->calendar(['date' => '2026-12-19'])->assertSee('data-day-open', false)->assertSee('Weekly closure: Every Sunday and Saturday from Dec 10, 2026')
            ->assertDontSee('data-day-reopen', false);
        $this->actingAs($this->admin)->post(route('admin.schedules.open-days.store'), ['date' => '2026-12-19', 'calendar_date' => '2026-12-19'])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-19']).'#day-panel');
        $this->assertSame(1, ScheduleClosure::count());
        $this->assertSame([], app(ScheduleAvailability::class)->closedDates(CarbonImmutable::parse('2026-12-19'), CarbonImmutable::parse('2026-12-19')));
        $this->calendar(['date' => '2026-12-19'])->assertSee('data-day-close', false)
            ->assertViewHas('monthDays', fn ($days) => $days['2026-12-20']['label'] === 'Closed');
    }

    public function test_multi_day_range_shows_information_only(): void
    {
        $this->closure('2026-12-23', '2026-12-27', 'Christmas break');
        $this->calendar(['date' => '2026-12-24'])->assertSee('data-day-range', false)->assertSee('Closed by the range Dec 23, 2026 – Dec 27, 2026')
            ->assertSee('href="#closed-days"', false)->assertDontSee('data-day-reopen', false)->assertDontSee('data-day-open', false)->assertDontSee('data-day-close', false);
    }

    public function test_slot_actions_return_to_the_calendar_and_capacity_cannot_drop_below_active_bookings(): void
    {
        $slot = $this->slot('2026-12-14', '09:00', 10);
        $this->bookMany($slot, 3);
        $this->booking($slot, ReservationStatus::Cancelled);
        $this->calendar(['date' => '2026-12-14'])->assertSee('data-day-capacity', false)
            ->assertSee("3 residents are booked. This session can't be turned off. To stop this day for an emergency, use 'Close this day'.")
            ->assertSee('disabled aria-describedby="slot-lock-'.$slot->id.'"', false)->assertSee('data-day-close', false);

        $update = fn (int $capacity) => $this->actingAs($this->admin)->from(route('admin.schedules.calendar', ['date' => '2026-12-14']))
            ->patch(route('admin.schedules.days.capacity', '2026-12-14'), ['capacities' => [$slot->id => $capacity]]);
        $update(2)->assertSessionHasErrorsIn('dayCapacity', ['capacities.'.$slot->id]);
        $this->assertSame(10, $slot->fresh()->capacity);
        $update(3)->assertSessionHasNoErrors()->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel');
        $this->assertSame(3, $slot->fresh()->capacity);

        $this->actingAs($this->admin)->patch(route('admin.schedules.status', $slot), ['is_active' => '0'])
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($slot->fresh()->is_active);
        $free = $this->slot('2026-12-14', '13:00', 10);
        $this->patch(route('admin.schedules.status', $free), ['is_active' => '0'])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel');
        $this->assertFalse($free->fresh()->is_active);
        $this->assertSame(3, Reservation::occupyingSlot()->count());
    }

    // Needs action

    public function test_needs_action_lists_closed_date_and_inactive_slot_bookings(): void
    {
        $closedSlot = $this->slot('2026-12-24', '09:00', 10);
        $onClosed = $this->booking($closedSlot, ReservationStatus::Approved, $this->resident('Gabriela Silang'));
        $this->booking($closedSlot, ReservationStatus::Completed);
        $this->closure('2026-12-24', null, 'Christmas Eve');
        $inactive = $this->slot('2026-12-15', '13:00', 10, false);
        $onInactive = $this->booking($inactive, ReservationStatus::Pending, $this->resident('Apolinario Mabini'));
        $past = $this->slot('2026-12-09', '09:00', 10, false);
        $this->booking($past);
        $this->booking($this->slot('2026-12-16'));

        $rows = app(ScheduleCalendar::class)->needsAction();
        $this->assertSame([[$onInactive->id, 'Slot deactivated'], [$onClosed->id, 'Closed day — handle manually']],
            $rows->map(fn ($row) => [$row['reservation']->id, $row['reason']])->all());
        $this->assertSame(2, app(ScheduleCalendar::class)->needsActionCount());

        $this->calendar()->assertSee('data-needs-action', false)->assertSee('Gabriela Silang')->assertSee('Apolinario Mabini')
            ->assertSee('Request #'.$onClosed->id)->assertSee('Closed day — handle manually')->assertSee('Slot deactivated')
            ->assertSee('Tue, Dec 15, 2026 &middot; 1:00 PM – 2:00 PM', false)
            ->assertSee('href="'.route('admin.reservations.show', $onInactive).'"', false);

        $item = collect(app(AdminAttention::class)->items(fresh: true))->firstWhere('key', 'schedule_action');
        $this->assertSame([2, route('admin.schedules.calendar')], [$item->count, $item->url]);
    }

    public function test_no_needs_action_when_there_is_nothing_to_act_on(): void
    {
        $this->booking($this->slot('2026-12-14'));
        $this->closure('2026-12-20', null, 'Sunday');
        $this->calendar()->assertDontSee('data-needs-action', false);
        $this->assertSame(0, app(ScheduleCalendar::class)->needsActionCount());
        $this->assertNull(collect(app(AdminAttention::class)->items(fresh: true))->firstWhere('key', 'schedule_action'));
    }

    // Query budgets

    public function test_month_page_and_day_panel_use_a_fixed_number_of_queries(): void
    {
        $count = function (array $query): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->calendar($query)->assertOk();
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };
        $this->booking($this->slot('2026-12-14'));
        $this->booking($this->slot('2026-12-24'));
        $this->closure('2026-12-24');
        $small = $count(['date' => '2026-12-14']);
        foreach (['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-21', '2026-12-24'] as $date) {
            foreach (['08:00', '10:00', '13:00', '15:00'] as $time) {
                $slot = $this->slot($date, $time, 10, $time !== '15:00');
                $this->booking($slot, ReservationStatus::Approved, $this->resident('Resident '.$date.$time));
                $this->booking($slot, ReservationStatus::Completed);
            }
        }
        $this->closure('2026-12-28', '2026-12-30');
        $this->assertSame($small, $count(['date' => '2026-12-14']));
        // Calendar data: 3 month queries, 4 day-panel queries, at most 7 for the needs-action list (plus the shared layout).
        $this->assertLessThanOrEqual(40, $small);
    }

    // Philippine time

    public function test_today_and_month_follow_manila_time_whatever_the_app_timezone(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');
        config(['app.timezone' => 'America/Los_Angeles']);
        try {
            // 2026-12-31 08:30 in Los Angeles is already 2027-01-01 00:30 in Manila.
            $this->travelTo(CarbonImmutable::parse('2026-12-31 08:30:00', 'America/Los_Angeles'));
            $this->slot('2026-12-31', '09:00', 5);
            $this->calendar()->assertSee('January 2027')->assertViewHas('day', fn ($day) => $day['key'] === '2027-01-01' && $day['isToday'])
                ->assertViewHas('monthDays', fn ($days) => $days['2027-01-01']['isToday']);
            $this->calendar(['month' => '2026-12'])->assertViewHas('monthDays', fn ($days) => $days['2026-12-31']['label'] === 'Past');
        } finally {
            date_default_timezone_set($previous);
        }
    }

    // Residents

    public function test_residents_never_see_the_calendar_or_its_names(): void
    {
        $slot = $this->slot('2026-12-14', '09:00', 10);
        $this->booking($slot, ReservationStatus::Approved, $this->resident('Hidden Neighbor'));
        $this->actingAs($this->resident)->get(route('admin.schedules.calendar', ['date' => '2026-12-14']))->assertForbidden()->assertDontSee('Hidden Neighbor');
        $this->assertStringNotContainsString('Hidden Neighbor', json_encode(app(ScheduleAvailability::class)->month(2026, 12)));
        $this->actingAs($this->resident)->get(route('resident.home'))->assertOk()->assertDontSee('Hidden Neighbor')->assertDontSee(route('admin.schedules.calendar'), false);
    }
}
