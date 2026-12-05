<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\QrTicket;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\ScheduleAvailability;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 03: closures, open days, slot generation, availability and booking revalidation. */
class CalendarSchedulingTest extends TestCase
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
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Private Resident Name']);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function availability(): ScheduleAvailability
    {
        return app(ScheduleAvailability::class);
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'Asia/Manila');
    }

    /** @return array<string, string> */
    private function closed(string $from, string $to): array
    {
        return $this->availability()->closedDates($this->day($from), $this->day($to));
    }

    private function slot(string $date, string $start = '09:00', int $capacity = 5, string $end = ''): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => ($end ?: sprintf('%02d:%s', (int) $start + 1, substr($start, 3))).':00',
            'capacity' => $capacity, 'is_active' => true]);
    }

    private function booking(Schedule $schedule, ReservationStatus $status = ReservationStatus::Pending, ?User $owner = null): Reservation
    {
        $reservation = ($owner ?? $this->resident)->reservations()->make(['service_id' => $this->service->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => $schedule->date->toDateString(),
            'appointment_start_time' => $schedule->start_time, 'appointment_end_time' => $schedule->end_time])->save();

        return $reservation;
    }

    private function closeDates(string $start, ?string $end = null, string $reason = 'Barangay holiday')
    {
        return $this->actingAs($this->admin)->post(route('admin.schedules.closures.store'), array_filter(['type' => 'dates', 'start_date' => $start, 'end_date' => $end, 'reason' => $reason]));
    }

    private function closeWeekly(array $weekdays, string $start = '2026-12-10', ?string $end = null, string $reason = 'Office closed on weekends')
    {
        return $this->actingAs($this->admin)->post(route('admin.schedules.closures.store'), array_filter(['type' => 'weekly', 'weekdays' => $weekdays, 'start_date' => $start, 'end_date' => $end, 'reason' => $reason], fn ($value) => $value !== null));
    }

    private function openDay(string $date, ?string $reason = null)
    {
        return $this->actingAs($this->admin)->post(route('admin.schedules.open-days.store'), array_filter(['date' => $date, 'reason' => $reason]));
    }

    private function generate(array $overrides = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.schedules.generate'), [...[
            'start_date' => '2026-12-10', 'end_date' => '2026-12-16', 'weekdays' => [1, 2, 3, 4, 5],
            'start_time' => '09:00', 'end_time' => '11:00', 'slot_minutes' => 30, 'capacity' => 5,
        ], ...$overrides]);
    }

    private function startWizard(): void
    {
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id])
            ->assertRedirect(route('resident.reservations.requirements'));
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])->assertRedirect();
    }

    // Closures

    public function test_single_date_and_range_closures_close_exactly_their_dates(): void
    {
        $this->closeDates('2026-12-25', null, 'Christmas Day')->assertRedirect(route('admin.schedules.index'))->assertSessionHas('status', 'Closure saved: Dec 25, 2026.');
        $this->closeDates('2026-12-30', '2027-01-01', 'Year-end break')->assertSessionHas('status', 'Closure saved: Dec 30, 2026 – Jan 1, 2027.');

        $this->assertSame(['2026-12-25' => 'Christmas Day', '2026-12-30' => 'Year-end break', '2026-12-31' => 'Year-end break', '2027-01-01' => 'Year-end break'],
            $this->closed('2026-12-24', '2027-01-02'));
        $single = ScheduleClosure::where('reason', 'Christmas Day')->firstOrFail();
        $this->assertSame(['dates', '2026-12-25', '2026-12-25', null], [$single->type, $single->start_date->toDateString(), $single->end_date->toDateString(), $single->weekdays]);
        $this->assertSame(2, AuditLog::where('action', 'created_schedule_closure')->count());
    }

    public function test_weekly_closures_with_and_without_an_end_date(): void
    {
        $this->closeWeekly([0], '2026-12-10', null, 'Closed on Sundays')->assertSessionHasNoErrors();
        $this->closeWeekly([6], '2026-12-10', '2026-12-19', 'Closed on December Saturdays')->assertSessionHasNoErrors();

        $this->assertSame(['2026-12-12' => 'Closed on December Saturdays', '2026-12-13' => 'Closed on Sundays', '2026-12-19' => 'Closed on December Saturdays',
            '2026-12-20' => 'Closed on Sundays', '2026-12-27' => 'Closed on Sundays'], $this->closed('2026-12-10', '2026-12-31'));
        // Open-ended: still closes a Sunday far ahead.
        $this->assertSame(['2027-06-06' => 'Closed on Sundays'], $this->closed('2027-06-05', '2027-06-07'));
        $this->assertSame('Every Sunday from Dec 10, 2026', ScheduleClosure::where('reason', 'Closed on Sundays')->first()->label());
        $this->assertSame('Every Saturday, Dec 10, 2026 – Dec 19, 2026', ScheduleClosure::where('reason', 'Closed on December Saturdays')->first()->label());
    }

    public function test_open_day_overrides_a_weekly_closure_but_not_a_date_closure(): void
    {
        $this->closeWeekly([0]);
        $this->openDay('2026-12-13', 'Sunday service day')->assertSessionHasNoErrors()->assertSessionHas('status', 'Open day saved: Dec 13, 2026. It overrides weekly closures, not closed date ranges.');
        $this->closeDates('2026-12-20', null, 'Fiesta');
        $this->openDay('2026-12-20')->assertSessionHasNoErrors();

        $closed = $this->closed('2026-12-13', '2026-12-27');
        $this->assertArrayNotHasKey('2026-12-13', $closed);
        $this->assertSame('Fiesta', $closed['2026-12-20']);
        $this->assertSame('Office closed on weekends', $closed['2026-12-27']);
        $this->assertSame(2, AuditLog::where('action', 'created_schedule_open_day')->count());

        $this->actingAs($this->admin)->delete(route('admin.schedules.open-days.destroy', ScheduleOpenDay::whereDate('date', '2026-12-13')->first()))
            ->assertSessionHas('status', 'Open day removed.');
        $this->assertArrayHasKey('2026-12-13', $this->closed('2026-12-13', '2026-12-13'));
        $this->assertSame(1, AuditLog::where('action', 'deleted_schedule_open_day')->count());
    }

    public function test_overlapping_closures_and_removing_one_reopens_only_uncovered_dates(): void
    {
        $this->closeDates('2026-12-24', '2026-12-26', 'Holidays');
        $this->closeDates('2026-12-25', null, 'Christmas Day');
        $this->closeWeekly([6], '2026-12-10', null, 'Saturdays');
        $this->assertSame(['2026-12-24', '2026-12-25', '2026-12-26'], array_keys($this->closed('2026-12-24', '2026-12-26')));

        $this->actingAs($this->admin)->delete(route('admin.schedules.closures.destroy', ScheduleClosure::where('reason', 'Holidays')->first()))
            ->assertSessionHas('status', 'Closure removed. Its dates are open again unless another closure covers them.');
        // Dec 25 stays closed by its own closure, Dec 26 (a Saturday) by the weekly one; only Dec 24 reopens.
        $this->assertSame(['2026-12-25' => 'Christmas Day', '2026-12-26' => 'Saturdays'], $this->closed('2026-12-24', '2026-12-26'));
        $this->assertSame(1, AuditLog::where('action', 'deleted_schedule_closure')->count());
    }

    public static function invalidClosures(): array
    {
        return [
            'past start' => [['type' => 'dates', 'start_date' => '2026-12-09', 'reason' => 'x'], 'closure', 'start_date'],
            'missing reason' => [['type' => 'dates', 'start_date' => '2026-12-11'], 'closure', 'reason'],
            'long reason' => [['type' => 'dates', 'start_date' => '2026-12-11', 'reason' => str_repeat('a', 256)], 'closure', 'reason'],
            'end before start' => [['type' => 'dates', 'start_date' => '2026-12-12', 'end_date' => '2026-12-11', 'reason' => 'x'], 'closure', 'end_date'],
            'range over 366 days' => [['type' => 'dates', 'start_date' => '2026-12-10', 'end_date' => '2027-12-11', 'reason' => 'x'], 'closure', 'end_date'],
            'bad type' => [['type' => 'monthly', 'start_date' => '2026-12-11', 'reason' => 'x'], 'closure', 'type'],
            'weekly without weekdays' => [['type' => 'weekly', 'start_date' => '2026-12-11', 'reason' => 'x'], 'weekly', 'weekdays'],
            'weekly bad weekday' => [['type' => 'weekly', 'weekdays' => [7], 'start_date' => '2026-12-11', 'reason' => 'x'], 'weekly', 'weekdays.0'],
            'weekly past start' => [['type' => 'weekly', 'weekdays' => [0], 'start_date' => '2026-12-01', 'reason' => 'x'], 'weekly', 'start_date'],
        ];
    }

    #[DataProvider('invalidClosures')]
    public function test_closure_validation(array $input, string $bag, string $field): void
    {
        $this->actingAs($this->admin)->post(route('admin.schedules.closures.store'), $input)->assertSessionHasErrorsIn($bag, [$field]);
        $this->assertSame(0, ScheduleClosure::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_range_limits_and_open_day_validation(): void
    {
        $this->closeDates('2026-12-10', '2027-12-10', 'One full year')->assertSessionHasNoErrors();
        $this->assertSame(1, ScheduleClosure::count());
        $this->openDay('2026-12-09')->assertSessionHasErrorsIn('openDay', ['date']);
        $this->openDay('2026-12-12', str_repeat('a', 256))->assertSessionHasErrorsIn('openDay', ['reason']);
        $this->openDay('2026-12-12')->assertSessionHasNoErrors();
        $this->openDay('2026-12-12')->assertSessionHasErrorsIn('openDay', ['date' => 'This date is already an open day.']);
        $this->assertSame(1, ScheduleOpenDay::count());
    }

    public function test_closing_keeps_existing_bookings_and_lists_them(): void
    {
        $slot = $this->slot('2026-12-15');
        $kept = $this->booking($slot);
        $this->booking($this->slot('2026-12-15', '13:00'), ReservationStatus::Completed, User::factory()->residencyApproved()->create(['role' => UserRole::Resident]));
        $sunday = $this->booking($this->slot('2026-12-20'), ReservationStatus::Approved, User::factory()->residencyApproved()->create(['role' => UserRole::Resident]));

        $this->closeDates('2026-12-15', null, 'Barangay assembly')
            ->assertSessionHas('status', 'Closure saved: Dec 15, 2026. 1 active request is booked on these dates and kept as they are. Review them and contact the residents if needed.');
        $this->assertSame(ReservationStatus::Pending, $kept->fresh()->status);
        $this->assertTrue($slot->fresh()->is_active);
        $this->assertSame(3, Schedule::count());

        $listed = $this->availability()->bookingsOn($this->day('2026-12-15'), $this->day('2026-12-15'));
        $this->assertSame([$kept->id], $listed->pluck('id')->all());
        $this->closeWeekly([0], '2026-12-10', null, 'Sundays')->assertSessionHas('status', fn ($status) => str_contains($status, '1 active request is booked'));
        $this->assertSame([$sunday->id], $this->availability()->bookingsAffectedBy(ScheduleClosure::where('reason', 'Sundays')->first())->pluck('id')->all());
    }

    public function test_calendar_actions_are_admin_only(): void
    {
        $closure = new ScheduleClosure;
        $closure->forceFill(['type' => 'dates', 'start_date' => '2026-12-25', 'end_date' => '2026-12-25', 'reason' => 'x', 'created_by' => $this->admin->id])->save();
        $openDay = new ScheduleOpenDay;
        $openDay->forceFill(['date' => '2026-12-13', 'created_by' => $this->admin->id])->save();
        $requests = [
            ['post', route('admin.schedules.closures.store'), ['type' => 'dates', 'start_date' => '2026-12-11', 'reason' => 'x']],
            ['post', route('admin.schedules.open-days.store'), ['date' => '2026-12-12']],
            ['post', route('admin.schedules.generate'), ['start_date' => '2026-12-11', 'end_date' => '2026-12-11', 'weekdays' => [5], 'start_time' => '09:00', 'end_time' => '10:00', 'slot_minutes' => 30, 'capacity' => 5]],
            ['delete', route('admin.schedules.closures.destroy', $closure), []],
            ['delete', route('admin.schedules.open-days.destroy', $openDay), []],
        ];
        foreach ($requests as [$method, $url, $data]) {
            $this->actingAs($this->resident)->{$method}($url, $data)->assertForbidden();
        }
        auth()->logout();
        foreach ($requests as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertRedirect(route('login'));
        }
        $this->assertSame([1, 1, 0], [ScheduleClosure::count(), ScheduleOpenDay::count(), Schedule::count()]);
    }

    // Slot generation

    public function test_generate_creates_slots_and_skips_closed_existing_and_past_slots(): void
    {
        $this->closeDates('2026-12-15', null, 'Assembly');
        $this->slot('2026-12-11', '09:00', 9, '09:30');

        // Thu 10, Fri 11, Mon 14, Tue 15 (closed), Wed 16: 5 days x 4 slots. Today 09:00, 09:30 and 10:00 have started.
        $this->generate()->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Created 12 slots. Skipped: 4 on closed dates, 1 already existing, 3 already started.');
        $this->assertSame(13, Schedule::count());
        $this->assertSame(0, Schedule::whereDate('date', '2026-12-15')->count());
        $this->assertSame(['10:30:00'], Schedule::whereDate('date', '2026-12-10')->pluck('start_time')->all());
        $this->assertSame(['09:00:00-09:30:00', '09:30:00-10:00:00', '10:00:00-10:30:00', '10:30:00-11:00:00'],
            Schedule::whereDate('date', '2026-12-14')->orderBy('start_time')->get()->map(fn ($s) => $s->start_time.'-'.$s->end_time)->all());
        $this->assertSame(9, Schedule::whereDate('date', '2026-12-11')->where('start_time', '09:00:00')->value('capacity'));
        $this->assertSame(12, Schedule::where('capacity', 5)->where('is_active', true)->count());
        $this->assertSame(12, AuditLog::where('action', 'created_schedule')->count());

        // Running it again creates nothing new.
        $this->generate()->assertSessionHas('status', 'Created 0 slots. Skipped: 4 on closed dates, 13 already existing, 3 already started.');
        $this->assertSame(13, Schedule::count());
    }

    public function test_generate_respects_slot_length(): void
    {
        $this->generate(['start_date' => '2026-12-11', 'end_date' => '2026-12-11', 'weekdays' => [5], 'start_time' => '08:00', 'end_time' => '09:10', 'slot_minutes' => 15])
            ->assertSessionHas('status', 'Created 4 slots.');
        $this->generate(['start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'weekdays' => [1], 'start_time' => '08:00', 'end_time' => '10:00', 'slot_minutes' => 60])
            ->assertSessionHas('status', 'Created 2 slots.');
        $this->assertSame(['08:45:00', '09:00:00'], [Schedule::whereDate('date', '2026-12-11')->max('start_time'), Schedule::whereDate('date', '2026-12-11')->max('end_time')]);
    }

    public static function invalidGenerations(): array
    {
        return [
            'slot length' => [['slot_minutes' => 20], 'slot_minutes'],
            'capacity zero' => [['capacity' => 0], 'capacity'],
            'capacity over 500' => [['capacity' => 501], 'capacity'],
            'range over 92 days' => [['start_date' => '2026-12-10', 'end_date' => '2027-03-12'], 'end_date'],
            'end before start date' => [['start_date' => '2026-12-12', 'end_date' => '2026-12-11'], 'end_date'],
            'past start date' => [['start_date' => '2026-12-09'], 'start_date'],
            'no weekdays' => [['weekdays' => []], 'weekdays'],
            'end time not after start' => [['start_time' => '11:00', 'end_time' => '11:00'], 'end_time'],
            'range shorter than a slot' => [['start_time' => '09:00', 'end_time' => '09:20', 'slot_minutes' => 30], 'end_time'],
        ];
    }

    #[DataProvider('invalidGenerations')]
    public function test_generate_validation(array $overrides, string $field): void
    {
        $this->generate($overrides)->assertSessionHasErrorsIn('generate', [$field]);
        $this->assertSame(0, Schedule::count());
    }

    public function test_generate_accepts_exactly_92_days(): void
    {
        $this->generate(['start_date' => '2026-12-10', 'end_date' => '2027-03-11', 'weekdays' => [3], 'start_time' => '13:00', 'end_time' => '14:00', 'slot_minutes' => 60])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Created 13 slots.');
    }

    // Availability

    public function test_every_date_status(): void
    {
        $this->slot('2026-12-09');
        $this->closeWeekly([0], '2026-12-10', null, 'Closed on Sundays');
        $this->slot('2026-12-13');
        $full = $this->slot('2026-12-14', '09:00', 1);
        $this->booking($full);
        $few = $this->slot('2026-12-16', '09:00', 5);
        foreach (range(1, 3) as $i) {
            $this->booking($few, ReservationStatus::Approved, User::factory()->residencyApproved()->create(['role' => UserRole::Resident]));
        }
        $this->slot('2026-12-17');
        $this->slot('2027-02-08');
        $this->slot('2027-02-09');

        $days = $this->availability()->days($this->day('2026-12-09'), $this->day('2026-12-17'));
        $this->assertSame(['past', 'no_slots', 'no_slots', 'no_slots', 'closed', 'full', 'no_slots', 'few_left', 'available'], array_column($days, 'status'));
        $this->assertSame(['Closed on Sundays', 'Closed'], [$days['2026-12-13']['reason'], $days['2026-12-13']['label']]);
        $this->assertSame([], $days['2026-12-13']['slots']);
        $this->assertSame(2, $days['2026-12-16']['remaining']);
        $this->assertSame([0, 'full'], [$days['2026-12-14']['remaining'], $days['2026-12-14']['slots'][0]['status']]);

        $edge = $this->availability()->days($this->day('2027-02-08'), $this->day('2027-02-09'));
        $this->assertSame(['available', 'not_open_yet'], array_column($edge, 'status'));
        $this->assertSame([], $edge['2027-02-09']['slots']);
        $this->assertSame('2027-02-08', $this->availability()->lastBookableDate()->toDateString());
        config(['scheduling.max_days_ahead' => 30]);
        $this->assertSame('not_open_yet', $this->availability()->days($this->day('2027-01-11'), $this->day('2027-01-11'))['2027-01-11']['status']);
    }

    public static function fewLeftBoundaries(): array
    {
        return [
            'capacity 5, 3 left' => [3, 5, false], 'capacity 5, 2 left' => [2, 5, true], 'capacity 5, 1 left' => [1, 5, true],
            'capacity 20, 5 left' => [5, 20, false], 'capacity 20, 4 left (20%)' => [4, 20, true],
            'capacity 12, 3 left' => [3, 12, false], 'capacity 12, 2 left' => [2, 12, true],
            'capacity 100, 21 left' => [21, 100, false], 'capacity 100, 20 left' => [20, 100, true],
            'none left is Full, not few' => [0, 5, false],
        ];
    }

    #[DataProvider('fewLeftBoundaries')]
    public function test_few_left_boundaries(int $remaining, int $capacity, bool $expected): void
    {
        $this->assertSame($expected, ScheduleAvailability::isFewLeft($remaining, $capacity));
    }

    public function test_slot_statuses_including_a_slot_that_already_started_today(): void
    {
        $started = $this->slot('2026-12-10', '09:00');
        $atNow = $this->slot('2026-12-10', '10:00');
        $later = $this->slot('2026-12-10', '11:00', 5);
        $few = $this->slot('2026-12-11', '09:00', 5);
        foreach (range(1, 3) as $i) {
            $this->booking($few, ReservationStatus::Pending, User::factory()->residencyApproved()->create(['role' => UserRole::Resident]));
        }
        $this->booking($this->slot('2026-12-11', '10:00', 5), ReservationStatus::Completed);

        $status = fn (Schedule $slot) => $this->availability()->slot(Schedule::withCount('occupiedReservations')->find($slot->id))['status'];
        $this->assertSame(['past', 'past', 'available', 'few_left'], [$status($started), $status($atNow), $status($later), $status($few)]);
        // A completed request does not occupy a place.
        $this->assertSame(5, $this->availability()->days($this->day('2026-12-11'), $this->day('2026-12-11'))['2026-12-11']['slots'][1]['remaining']);
        $today = $this->availability()->days($this->day('2026-12-10'), $this->day('2026-12-10'))['2026-12-10'];
        $this->assertSame(['available', ['past', 'past', 'available']], [$today['status'], array_column($today['slots'], 'status')]);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 11:30:00', 'Asia/Manila'));
        $this->assertSame('past', $this->availability()->days($this->day('2026-12-10'), $this->day('2026-12-10'))['2026-12-10']['status']);
    }

    public function test_philippine_today_near_midnight_with_another_app_timezone(): void
    {
        $default = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');
        try {
            // 00:30 on Dec 11 in Manila is still Dec 10 in Los Angeles and UTC.
            $this->travelTo(CarbonImmutable::parse('2026-12-11 00:30:00', 'Asia/Manila'));
            $this->slot('2026-12-10', '15:00');
            $this->slot('2026-12-11', '08:00');
            $this->slot('2027-02-09', '08:00');
            $this->assertSame('2026-12-11', $this->availability()->today()->toDateString());
            $this->assertSame('2027-02-09', $this->availability()->lastBookableDate()->toDateString());
            $days = $this->availability()->days($this->day('2026-12-10'), $this->day('2026-12-11'));
            $this->assertSame(['past', 'available'], array_column($days, 'status'));
            $this->assertSame('available', $this->availability()->days($this->day('2027-02-09'), $this->day('2027-02-09'))['2027-02-09']['status']);
        } finally {
            date_default_timezone_set($default);
        }
    }

    public function test_month_view_has_no_personal_data_and_a_fixed_query_budget(): void
    {
        $this->closeWeekly([0], '2026-12-10', null, 'Sundays');
        $measure = function (): array {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $month = $this->availability()->month(2026, 12);
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$month, $count];
        };
        $this->booking($this->slot('2026-12-14'));
        [$small, $smallCount] = $measure();
        foreach (range(15, 30) as $day) {
            foreach (['08:00', '09:00', '13:00'] as $start) {
                $this->booking($this->slot('2026-12-'.$day, $start), ReservationStatus::Pending, User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'name' => 'Other Private Name']));
            }
        }
        [$month, $count] = $measure();

        // Closures, open days and one grouped slot query, however many slots and bookings exist.
        $this->assertSame(3, $smallCount);
        $this->assertSame($smallCount, $count);
        $this->assertCount(31, $month);
        $this->assertCount(31, $small);
        $this->assertSame(['date', 'status', 'label', 'reason', 'remaining', 'slots'], array_keys($month['2026-12-15']));
        $this->assertSame(['id', 'start_time', 'end_time', 'remaining', 'status', 'label'], array_keys($month['2026-12-15']['slots'][0]));
        $json = json_encode($month);
        foreach (['Private Resident Name', 'Other Private Name', $this->resident->email, 'user_id', 'capacity', 'purpose'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
    }

    // Booking revalidation

    public function test_wizard_hides_closed_and_out_of_window_slots(): void
    {
        $open = $this->slot('2026-12-11');
        $this->slot('2026-12-13');
        $this->slot('2027-02-09');
        $lastDay = $this->slot('2027-02-08');
        $this->closeWeekly([0]);
        $this->startWizard();

        $this->get(route('resident.reservations.schedule'))->assertOk()
            ->assertViewHas('schedules', fn ($page) => collect($page->items())->pluck('id')->all() === [$open->id, $lastDay->id])
            ->assertDontSee('Sunday, December 13, 2026')->assertDontSee('Tuesday, February 9, 2027');
    }

    public function test_select_and_store_reject_closed_and_out_of_window_dates_and_create_nothing(): void
    {
        $sunday = $this->slot('2026-12-13');
        $beyond = $this->slot('2027-02-09');
        $later = $this->slot('2026-12-15');
        $lastDay = $this->slot('2027-02-08');
        $this->closeWeekly([0]);
        $this->startWizard();

        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $sunday->id])
            ->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => ScheduleAvailability::CLOSED_MESSAGE]);
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $beyond->id])
            ->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => ScheduleAvailability::NOT_OPEN_MESSAGE]);

        // Chosen while open, closed before the final submit.
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $later->id])->assertRedirect(route('resident.reservations.confirm'));
        $token = session('reservation_wizard.confirmation_token');
        $this->closeDates('2026-12-15', null, 'Assembly');
        $this->actingAs($this->resident)->post(route('resident.reservations.store'), ['confirmation_token' => $token])
            ->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => ScheduleAvailability::CLOSED_MESSAGE]);
        $this->assertNull(session('reservation_wizard.schedule_id'));

        // Chosen inside the window, the window shrinks before the final submit.
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $lastDay->id])->assertRedirect(route('resident.reservations.confirm'));
        $token = session('reservation_wizard.confirmation_token');
        config(['scheduling.max_days_ahead' => 30]);
        $this->post(route('resident.reservations.store'), ['confirmation_token' => $token])
            ->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => ScheduleAvailability::NOT_OPEN_MESSAGE]);

        $this->assertSame([0, 0, 0], [Reservation::count(), QrTicket::count(), DB::table('notifications')->count()]);
    }

    public function test_an_open_day_can_be_booked_and_existing_rules_still_apply(): void
    {
        $sunday = $this->slot('2026-12-13', '09:00', 1);
        $this->closeWeekly([0]);
        $this->openDay('2026-12-13');
        $this->startWizard();
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $sunday->id])->assertRedirect(route('resident.reservations.confirm'));
        $this->post(route('resident.reservations.store'), ['confirmation_token' => session('reservation_wizard.confirmation_token')])
            ->assertRedirect(route('resident.home'));
        $this->assertSame(1, Reservation::count());
        $this->assertSame('2026-12-13', Reservation::first()->appointment_date->toDateString());

        // Capacity is still enforced on the open day.
        $other = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->actingAs($other)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()]);
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $sunday->id])
            ->assertSessionHasErrors(['reservation' => 'This schedule has just reached full capacity. Please choose another available schedule.']);
        $this->assertSame(1, Reservation::count());
    }

    // Admin attention

    public function test_admin_attention_ignores_slots_on_closed_dates(): void
    {
        $setup = fn () => collect(app(AdminAttention::class)->items(fresh: true))->first(fn (AttentionItem $item) => $item->key === 'setup_schedule');
        $this->slot('2026-12-12');
        $this->assertNull($setup());
        $this->closeWeekly([6]);
        $this->assertSame(1, $setup()?->count);
        $this->openDay('2026-12-12');
        $this->assertNull($setup());
    }

    public function test_schedules_page_shows_the_forms_and_current_closures(): void
    {
        $this->slot('2026-12-25');
        $this->closeDates('2026-12-25', null, 'Christmas Day');
        $this->closeWeekly([0], '2026-12-10', null, 'Sundays');
        $this->openDay('2026-12-13', 'Sunday service day');
        $this->actingAs($this->admin)->get(route('admin.schedules.index'))->assertOk()
            ->assertSee('data-generate-form', false)->assertSee('data-closure-form', false)
            ->assertSee('data-weekly-form', false)->assertSee('data-open-day-form', false)
            ->assertSee('Closed: Dec 25, 2026')->assertSee('Closed: Every Sunday from Dec 10, 2026')
            ->assertSee('Open day: Dec 13, 2026')->assertSee('Office closed &middot; Christmas Day', false);
        $this->actingAs($this->resident)->get(route('admin.schedules.index'))->assertForbidden();
    }

    public function test_migration_is_additive_and_reversible(): void
    {
        $this->slot('2026-12-11');
        $this->assertTrue(Schema::hasTable('schedule_closures') && Schema::hasTable('schedule_open_days'));
        $this->assertTrue(Schema::hasColumns('schedule_closures', ['id', 'type', 'start_date', 'end_date', 'weekdays', 'reason', 'created_by', 'created_at', 'updated_at']));
        $this->assertTrue(Schema::hasColumns('schedule_open_days', ['id', 'date', 'reason', 'created_by', 'created_at', 'updated_at']));
        Artisan::call('migrate:rollback', ['--database' => 'sqlite', '--force' => true,
            '--path' => 'database/migrations/2026_12_05_000038_create_schedule_closures_and_open_days.php']);
        $this->assertFalse(Schema::hasTable('schedule_closures') || Schema::hasTable('schedule_open_days'));
        $this->assertSame(1, Schedule::count(), 'existing schedules are untouched');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->assertTrue(Schema::hasTable('schedule_closures') && Schema::hasTable('schedule_open_days'));
    }
}
