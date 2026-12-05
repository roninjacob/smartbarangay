<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\ConfigurationAudit;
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

    public function test_nav_opens_the_calendar_and_the_list_is_one_click_away(): void
    {
        $this->calendar()->assertSee('href="'.route('admin.schedules.calendar').'"', false)
            ->assertSee('data-schedule-switch', false)->assertSee('href="'.route('admin.schedules.index').'"', false)
            ->assertSee('id="calendar-tools"', false)->assertSee('data-generate-form', false)->assertSee('data-closure-list', false);
        $this->actingAs($this->admin)->get(route('admin.schedules.index'))->assertOk()
            ->assertSee('data-schedule-switch', false)->assertSee('Barangay appointment slots');
        $this->assertSame('admin.schedules.calendar', collect(config('navigation.admin'))->flatten(1)->firstWhere('label', 'Schedules')['route']);
    }

    // Month grid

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
        $this->assertSame(['No slots', 1], [$days['2026-12-17']['label'], $days['2026-12-17']['needsAction']]);
        $this->assertSame('Past', $days['2026-12-09']['label']);
        $this->assertSame('No slots', $days['2026-12-18']['label']);
        $this->assertSame(0, $days['2026-12-14']['needsAction']);
        $response->assertSee('7/20 booked')->assertSee('1 slot')->assertSee('Closed · Christmas Eve')->assertSee('2 need action')->assertSee('1 need action')
            ->assertSee('aria-label="Monday, December 14, 2026: Available, 7 of 20 places booked, 1 slot"', false)
            ->assertSee('aria-label="Thursday, December 24, 2026: Closed · Christmas Eve, 2 of 10 places booked, 1 slot, 2 need action"', false)
            ->assertSee('aria-label="Thursday, December 10, 2026: No slots, today"', false);

        $this->slot('2027-02-09', '09:00', 10);
        $this->calendar(['month' => '2027-02'])->assertViewHas('monthDays', fn ($days) => $days['2027-02-09']['label'] === 'Not open yet'
            && $days['2027-02-08']['label'] === 'No slots');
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
            ->assertSee('Capacity 10 &middot; 2 booked &middot; 8 remaining', false)
            ->assertSee('Other requests (2)')->assertSee('href="'.route('admin.reservations.show', $done).'"', false)
            ->assertSee('href="'.route('admin.reservations.show', $cancelled).'"', false);
        $this->assertSame([$first->id, $second->id], collect($response->viewData('daySlots')[0]['booked'])->pluck('id')->all());
        $this->assertSame(2, $response->viewData('day')['booked']);
        $response->assertSee('data-day-actions', false)->assertSee('2 active bookings will be kept; contact these residents.');
    }

    public function test_past_day_is_view_only(): void
    {
        $slot = $this->slot('2026-12-09', '09:00', 10);
        $this->booking($slot, ReservationStatus::Completed);
        $this->calendar(['date' => '2026-12-09'])->assertOk()->assertSee('data-day-readonly', false)->assertSee('Past days are view-only')
            ->assertDontSee('data-day-actions', false)->assertDontSee('data-day-close', false)->assertDontSee('data-day-generate', false)
            ->assertDontSee(route('admin.schedules.status', $slot), false)->assertSee('Other requests (1)');
    }

    // Actions

    public function test_close_this_day_keeps_bookings_and_creates_only_a_closure(): void
    {
        $slot = $this->slot('2026-12-14', '09:00', 10);
        $this->bookMany($slot, 3);
        $before = Reservation::orderBy('id')->get(['id', 'status', 'schedule_id'])->toArray();
        $this->calendar(['date' => '2026-12-14'])->assertSee('3 active bookings will be kept; contact these residents.');

        $this->actingAs($this->admin)->post(route('admin.schedules.closures.store'), ['type' => 'dates', 'start_date' => '2026-12-14',
            'reason' => 'Barangay assembly', 'day_panel' => '1', 'calendar_date' => '2026-12-14'])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel')
            ->assertSessionHas('status', fn ($status) => str_contains($status, '3 active requests are booked on these dates and kept'));

        $this->assertSame(1, ScheduleClosure::count());
        $closure = ScheduleClosure::first();
        $this->assertSame(['dates', '2026-12-14', '2026-12-14'], [$closure->type, $closure->start_date->toDateString(), $closure->end_date->toDateString()]);
        $this->assertSame(0, ScheduleOpenDay::count());
        $this->assertSame(1, Schedule::count());
        $this->assertTrue($slot->fresh()->is_active);
        $this->assertSame($before, Reservation::orderBy('id')->get(['id', 'status', 'schedule_id'])->toArray());
        $this->calendar(['date' => '2026-12-14'])->assertSee('data-day-reopen', false)->assertSee('3 need action');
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
            ->assertSee('tools=open', false)->assertDontSee('data-day-reopen', false)->assertDontSee('data-day-open', false)->assertDontSee('data-day-close', false);
        $this->calendar(['date' => '2026-12-24', 'tools' => 'open'])->assertSee('id="calendar-tools" class="dashboard-panel admin-cal-tools"  open', false);
    }

    public function test_add_slots_for_this_day_creates_slots_only_on_that_date(): void
    {
        $this->calendar(['date' => '2026-12-14'])->assertSee('name="weekdays[]" value="1"', false);
        $this->actingAs($this->admin)->post(route('admin.schedules.generate'), ['start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'weekdays' => [1],
            'start_time' => '08:00', 'end_time' => '10:00', 'slot_minutes' => 60, 'capacity' => 8, 'day_panel' => '1', 'calendar_date' => '2026-12-14'])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel');
        $this->assertSame(['2026-12-14'], Schedule::pluck('date')->map->toDateString()->unique()->values()->all());
        $this->assertSame(2, Schedule::count());

        $this->actingAs($this->admin)->post(route('admin.schedules.generate'), ['start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'weekdays' => [1],
            'start_time' => '10:00', 'end_time' => '09:00', 'slot_minutes' => 60, 'capacity' => 8, 'day_panel' => '1', 'calendar_date' => '2026-12-14'])
            ->assertSessionHasErrors(['end_time'], null, 'daySlots');
    }

    public function test_slot_actions_return_to_the_calendar_and_capacity_cannot_drop_below_active_bookings(): void
    {
        $slot = $this->slot('2026-12-14', '09:00', 10);
        $this->bookMany($slot, 3);
        $this->booking($slot, ReservationStatus::Cancelled);
        $this->calendar(['date' => '2026-12-14'])->assertSee(route('admin.schedules.edit', ['schedule' => $slot, 'return_filters' => ['calendar' => '2026-12-14']]), false)
            ->assertSee('Keep 3 active bookings and deactivate');
        $this->actingAs($this->admin)->get(route('admin.schedules.edit', ['schedule' => $slot, 'return_filters' => ['calendar' => '2026-12-14']]))->assertOk()
            ->assertSee(e(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel'), false);

        $update = fn (int $capacity) => $this->actingAs($this->admin)->from(route('admin.schedules.calendar', ['date' => '2026-12-14']))
            ->put(route('admin.schedules.update', $slot), ['date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => $capacity,
                'edit_revision' => app(ConfigurationAudit::class)->revision($slot->fresh()), 'return_filters' => ['calendar' => '2026-12-14']]);
        $update(2)->assertSessionHasErrors('capacity');
        $this->assertSame(10, $slot->fresh()->capacity);
        $update(3)->assertSessionHasNoErrors()->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel');
        $this->assertSame(3, $slot->fresh()->capacity);

        $this->actingAs($this->admin)->patch(route('admin.schedules.status', $slot), ['is_active' => '0', 'confirm_deactivate' => '1', 'return_filters' => ['calendar' => '2026-12-14']])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel');
        $this->assertFalse($slot->fresh()->is_active);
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
        $this->assertSame([[$onInactive->id, 'Slot deactivated'], [$onClosed->id, 'Office closed']],
            $rows->map(fn ($row) => [$row['reservation']->id, $row['reason']])->all());
        $this->assertSame(2, app(ScheduleCalendar::class)->needsActionCount());

        $this->calendar()->assertSee('data-needs-action', false)->assertSee('Gabriela Silang')->assertSee('Apolinario Mabini')
            ->assertSee('Request #'.$onClosed->id)->assertSee('Office closed')->assertSee('Slot deactivated')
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
