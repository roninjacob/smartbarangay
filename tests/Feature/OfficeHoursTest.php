<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Requests\Admin\GenerateSchedulesRequest;
use App\Models\AuditLog;
use App\Models\BarangaySetting;
use App\Models\OfficeHour;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\ConfigurationAudit;
use App\Services\OfficeHoursSessions;
use App\Services\ResidentAttention;
use App\Services\ScheduleCalendar;
use App\Services\ScheduledNotifications;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 04b: office hours, the sessions they create, the day panel actions and the labels residents see. */
class OfficeHoursTest extends TestCase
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
        // Thursday 2026-12-10, 10:00 Philippine time: today's morning session has started. The window ends on 2027-02-08.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    /** Mon–Fri, both sessions, 08:00–12:00 and 13:00–17:00, 20 people: the suggested defaults. */
    private function form(array $overrides = [], ?array $days = null): array
    {
        $days ??= collect([1, 2, 3, 4, 5])->mapWithKeys(fn ($day) => [$day => ['open' => '1', 'morning' => '1', 'afternoon' => '1']])->all();

        return [...['morning_start' => '08:00', 'morning_end' => '12:00', 'afternoon_start' => '13:00', 'afternoon_end' => '17:00',
            'capacity' => '20', 'days' => $days], ...$overrides];
    }

    private function save(array $overrides = [], ?array $days = null): TestResponse
    {
        return $this->actingAs($this->admin)->put(route('admin.schedules.office-hours.update'), $this->form($overrides, $days));
    }

    private function sessionsOn(string $date): array
    {
        return Schedule::whereDate('date', $date)->orderBy('start_time')->get()
            ->map(fn (Schedule $slot) => $slot->start_time.'-'.$slot->end_time.'/'.$slot->capacity.($slot->source ? '' : '/hand'))->all();
    }

    private function slot(string $date, string $start, string $end, int $capacity = 5, ?string $source = null): Schedule
    {
        $slot = new Schedule(['date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => $capacity]);
        $slot->forceFill(['is_active' => true, 'source' => $source])->save();

        return $slot;
    }

    private function booking(Schedule $schedule, ReservationStatus $status = ReservationStatus::Pending): Reservation
    {
        $owner = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $reservation = $owner->reservations()->make(['service_id' => $this->service->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => $schedule->date->toDateString(),
            'appointment_start_time' => $schedule->start_time, 'appointment_end_time' => $schedule->end_time])->save();

        return $reservation;
    }

    private function calendar(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('admin.schedules.calendar', $query));
    }

    private function setupItem(): ?AttentionItem
    {
        return collect(app(AdminAttention::class)->items(fresh: true))->first(fn (AttentionItem $item) => $item->key === 'setup_schedule');
    }

    // Office hours card

    public function test_empty_office_hours_show_the_defaults_and_point_setup_at_the_card(): void
    {
        $this->calendar()->assertOk()
            ->assertSee('class="sched-card-details"  open  data-office-editor', false)->assertSee('Set up office hours')
            ->assertSee('Not set yet. Residents can book once you save them.')
            ->assertSee('name="morning_start" type="time" step="60" required value="08:00"', false)
            ->assertSee('name="afternoon_end" type="time" step="60" required value="17:00"', false)
            ->assertSee('name="capacity" type="number" min="1" max="500" step="1" required value="20"', false)
            ->assertSee('name="days[1][open]" value="1" checked', false)->assertDontSee('name="days[6][open]" value="1" checked', false);
        $item = $this->setupItem();
        $this->assertSame('Setup: set your office hours so residents can book', $item->label);
        $this->assertSame(route('admin.schedules.calendar').'#office-hours', $item->url);
    }

    public function test_saving_creates_sessions_for_the_window_audits_and_collapses_the_card(): void
    {
        $this->save()->assertSessionHasNoErrors()->assertRedirect(route('admin.schedules.calendar'))
            ->assertSessionHas('status', 'Office hours saved. 85 sessions are open for the next 60 days.');

        $this->assertSame(10, OfficeHour::count());
        // 43 weekdays from Dec 10 to Feb 8, two sessions each, less this morning's session that already started.
        $this->assertSame(85, Schedule::where('source', Schedule::SOURCE_OFFICE_HOURS)->count());
        $this->assertSame(['13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-10'));
        $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2027-02-08'));
        $this->assertSame([], $this->sessionsOn('2026-12-12'));
        $this->assertSame(10, AuditLog::where('action', 'created_office_hour')->count());
        $run = AuditLog::where('action', OfficeHoursSessions::AUDIT_ACTION)->sole();
        $this->assertSame(['office_hours' => 'Mon–Fri · Morning 8:00–12:00 · Afternoon 1:00–5:00 · 20 per session',
            'created' => 85, 'updated' => 0, 'removed' => 0, 'kept' => 0, 'turned_off' => 0, 'old_times' => 0, 'locked_days' => 0], $run->new_values);
        $this->assertNull($this->setupItem());

        $this->calendar()->assertDontSee('class="sched-card-details"  open  data-office-editor', false)->assertSee('Edit office hours')
            ->assertSee('Mon–Fri · Morning 8:00–12:00 · Afternoon 1:00–5:00 · 20 per session');

        // Saving the same hours again changes nothing.
        $this->save()->assertSessionHas('status', 'Office hours saved. 85 sessions are open for the next 60 days.');
        $this->assertSame(10, AuditLog::where('action', 'created_office_hour')->count());
        $this->assertSame(0, AuditLog::where('action', 'updated_office_hour')->count());
        $this->assertSame(85, Schedule::count());
    }

    public function test_per_day_capacity_and_single_session_days_are_saved_and_shown(): void
    {
        $days = [1 => ['open' => '1', 'morning' => '1', 'afternoon' => '1', 'capacity' => '35'], 2 => ['open' => '1', 'morning' => '1', 'afternoon' => '1'],
            3 => ['open' => '1', 'morning' => '1'], 6 => ['open' => '1', 'afternoon' => '1']];
        $this->save([], $days)->assertSessionHasNoErrors();
        $this->assertSame(['08:00:00-12:00:00/35', '13:00:00-17:00:00/35'], $this->sessionsOn('2026-12-14'));
        $this->assertSame(['08:00:00-12:00:00/20'], $this->sessionsOn('2026-12-16'));
        $this->assertSame(['13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-12'));
        $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-15'));
        $this->assertSame([], $this->sessionsOn('2026-12-17'));

        $settings = app(OfficeHoursSessions::class)->settings();
        $this->assertSame([35, null, null], [$settings['days'][1]['capacity'], $settings['days'][3]['capacity'], $settings['days'][6]['capacity']]);
        $this->assertSame([true, false], [$settings['days'][3]['morning'], $settings['days'][3]['afternoon']]);
        $this->assertSame('Mon–Wed, Sat · Morning 8:00–12:00 · Afternoon 1:00–5:00 · 20 per session', app(OfficeHoursSessions::class)->summary($settings));
    }

    public static function invalidOfficeHours(): array
    {
        return [
            'morning ends before it starts' => [['morning_end' => '07:00'], null, 'morning_end'],
            'morning starts at noon' => [['morning_start' => '12:00', 'morning_end' => '12:30'], null, 'morning_start'],
            'afternoon starts before noon' => [['afternoon_start' => '11:30', 'morning_end' => '11:00'], null, 'afternoon_start'],
            'afternoon ends before it starts' => [['afternoon_end' => '12:30'], null, 'afternoon_end'],
            'morning overlaps afternoon' => [['morning_end' => '13:30'], null, 'morning_end'],
            'bad time' => [['morning_start' => '8am'], null, 'morning_start'],
            'capacity zero' => [['capacity' => '0'], null, 'capacity'],
            'capacity over 500' => [['capacity' => '501'], null, 'capacity'],
            'day capacity over 500' => [[], [1 => ['open' => '1', 'morning' => '1', 'capacity' => '501']], 'days.1.capacity'],
            'open day without a session' => [[], [1 => ['open' => '1'], 2 => ['open' => '1', 'morning' => '1']], 'days.1'],
            'nothing open' => [[], [1 => ['morning' => '1']], 'days'],
            'unknown weekday' => [[], [7 => ['open' => '1', 'morning' => '1']], 'days'],
        ];
    }

    #[DataProvider('invalidOfficeHours')]
    public function test_office_hours_validation(array $overrides, ?array $days, string $field): void
    {
        $this->save($overrides, $days)->assertSessionHasErrorsIn('officeHours', [$field]);
        $this->assertSame([0, 0, 0], [OfficeHour::count(), Schedule::count(), AuditLog::count()]);
    }

    public function test_validation_errors_keep_the_card_open_with_the_entered_values(): void
    {
        $this->from(route('admin.schedules.calendar'))->save(['capacity' => '0', 'morning_start' => '07:30'])->assertRedirect(route('admin.schedules.calendar'));
        $this->calendar()->assertSee('People per session must be at least 1.')
            ->assertSee('class="sched-card-details"  open  data-office-editor', false)->assertSee('value="07:30"', false);
    }

    public function test_office_hours_are_admin_only(): void
    {
        $this->actingAs($this->resident)->put(route('admin.schedules.office-hours.update'), $this->form())->assertForbidden();
        auth()->logout();
        $this->put(route('admin.schedules.office-hours.update'), $this->form())->assertRedirect(route('login'));
        $this->assertSame([0, 0], [OfficeHour::count(), Schedule::count()]);
    }

    // Sync rules

    public function test_sessions_skip_closed_dates_and_days_with_a_hand_made_slot(): void
    {
        $closure = new ScheduleClosure;
        $closure->forceFill(['type' => 'dates', 'start_date' => '2026-12-24', 'end_date' => '2026-12-25', 'reason' => 'Christmas', 'created_by' => $this->admin->id])->save();
        $this->slot('2026-12-14', '09:00:00', '10:00:00');
        $this->save()->assertSessionHasNoErrors();

        $this->assertSame([], $this->sessionsOn('2026-12-24'));
        $this->assertSame([], $this->sessionsOn('2026-12-25'));
        $this->assertSame(['09:00:00-10:00:00/5/hand'], $this->sessionsOn('2026-12-14'));

        // Removing the closure brings its sessions back.
        $this->actingAs($this->admin)->delete(route('admin.schedules.closures.destroy', $closure))->assertSessionHasNoErrors();
        $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-24'));
    }

    public function test_changing_office_hours_updates_free_sessions_and_keeps_booked_ones(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $booked = Schedule::whereDate('date', '2026-12-14')->where('start_time', '08:00:00')->sole();
        $this->booking($booked, ReservationStatus::Approved);
        $this->booking($booked);
        $fridayBooked = Schedule::whereDate('date', '2026-12-18')->where('start_time', '13:00:00')->sole();
        $this->booking($fridayBooked);
        $before = Reservation::orderBy('id')->get(['id', 'status', 'schedule_id', 'appointment_start_time'])->toArray();

        // New morning times, capacity 1 and Friday closed.
        $days = collect([1, 2, 3, 4])->mapWithKeys(fn ($day) => [$day => ['open' => '1', 'morning' => '1', 'afternoon' => '1']])->all();
        $this->save(['morning_start' => '09:00', 'capacity' => '1'], $days)->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($status) => str_contains($status, ' 2 booked sessions stay on with their old times.'));

        $this->assertSame(['08:00:00-12:00:00/2', '13:00:00-17:00:00/1'], $this->sessionsOn('2026-12-14'));
        $this->assertSame(['09:00:00-12:00:00/1', '13:00:00-17:00:00/1'], $this->sessionsOn('2026-12-15'));
        // Friday is no longer open: its booked session stays on as it was.
        $this->assertSame(['13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-18'));
        $this->assertTrue($fridayBooked->fresh()->is_active);
        $this->assertTrue($booked->fresh()->is_active);
        $this->assertSame([], $this->sessionsOn('2026-12-25'));
        $this->assertSame($before, Reservation::orderBy('id')->get(['id', 'status', 'schedule_id', 'appointment_start_time'])->toArray());
        $this->assertSame(['office_hours' => 'Mon–Thu · Morning 9:00–12:00 · Afternoon 1:00–5:00 · 1 per session',
            'created' => 0, 'updated' => 67, 'removed' => 17, 'kept' => 2, 'turned_off' => 0, 'old_times' => 2, 'locked_days' => 2],
            AuditLog::where('action', OfficeHoursSessions::AUDIT_ACTION)->latest('id')->first()->new_values);
    }

    private function impact(array $overrides = [], ?array $days = null): TestResponse
    {
        return $this->actingAs($this->admin)->put(route('admin.schedules.office-hours.impact'), $this->form($overrides, $days));
    }

    private function slotOn(string $date, string $start = '08:00:00'): Schedule
    {
        return Schedule::whereDate('date', $date)->where('start_time', $start)->sole();
    }

    public function test_the_impact_lists_locked_days_with_counts_and_changes_nothing(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $this->booking($this->slotOn('2026-12-14'), ReservationStatus::Approved);
        $this->booking($this->slotOn('2026-12-14'));
        $this->booking($this->slotOn('2026-12-16'));
        $this->booking($this->slotOn('2026-12-18', '13:00:00'));
        $this->booking($this->slotOn('2026-12-21'), ReservationStatus::Cancelled);
        $before = [OfficeHour::orderBy('id')->get()->toArray(), Schedule::orderBy('id')->get()->toArray(), AuditLog::count()];

        $days = collect([1, 2, 3, 4])->mapWithKeys(fn ($day) => [$day => ['open' => '1', 'morning' => '1', 'afternoon' => '1']])->all();
        $this->impact(['morning_start' => '09:00'], $days)->assertOk()
            ->assertViewHas('impact', function ($impact) {
                return $impact->lockedDays() === 4
                    && $impact->times() === [['name' => 'Morning', 'old' => '8:00 AM – 12:00 PM', 'new' => '9:00 AM – 12:00 PM']]
                    && $impact->locked() === [
                        ['date' => 'Mon, Dec 14, 2026', 'session' => 'Morning · 8:00 AM – 12:00 PM', 'booked' => '2 booked'],
                        ['date' => 'Wed, Dec 16, 2026', 'session' => 'Morning · 8:00 AM – 12:00 PM', 'booked' => '1 booked'],
                        ['date' => 'Fri, Dec 18, 2026', 'session' => 'Afternoon · 1:00 PM – 5:00 PM', 'booked' => '1 booked'],
                        ['date' => 'Mon, Dec 21, 2026', 'session' => 'Morning · 8:00 AM – 12:00 PM', 'booked' => 'Past requests'],
                    ];
            })
            ->assertSee('4 days already have bookings and keep their booked sessions. Residents do not move and nothing is turned off.')
            ->assertSee('Stay on with their old times')->assertSee('All other days will use the new office hours.')->assertDontSee('Will be turned off');
        $this->assertSame($before, [OfficeHour::orderBy('id')->get()->toArray(), Schedule::orderBy('id')->get()->toArray(), AuditLog::count()]);
    }

    public function test_office_hours_save_without_a_question_when_nothing_booked_is_affected(): void
    {
        $this->impact()->assertNoContent();
        $this->save()->assertSessionHasNoErrors();
        $this->impact(['morning_start' => '09:00'])->assertNoContent();
        // Only the number of people changes, so a booked day keeps nothing back.
        $this->booking($this->slotOn('2026-12-14'));
        $this->impact(['capacity' => '30'])->assertNoContent();
        // Nobody visits on a closed day, so it raises no question.
        (new ScheduleClosure)->forceFill(['type' => 'dates', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'reason' => 'Holiday', 'created_by' => $this->admin->id])->save();
        $this->impact(['morning_start' => '09:00'])->assertNoContent();

        $this->impact(['morning_start' => '13:00'])->assertSessionHasErrors('morning_end', errorBag: 'officeHours');
        $this->actingAs($this->resident)->put(route('admin.schedules.office-hours.impact'), $this->form())->assertForbidden();
    }

    public function test_locked_days_keep_their_times_show_special_hours_and_notify_nobody(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $booked = $this->slotOn('2026-12-14');
        $owner = $this->booking($booked)->user;
        $this->calendar(['date' => '2026-12-14'])->assertDontSee('data-cal-lock', false)->assertDontSee('data-special-hours', false);
        $notifications = DB::table('notifications')->count();

        $this->save(['morning_start' => '09:00', 'morning_end' => '11:00'])->assertSessionHasNoErrors();

        $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-14'));
        $this->assertSame(['09:00:00-11:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-15'));
        $this->assertSame($notifications, DB::table('notifications')->count());
        $this->assertSame(0, $owner->notifications()->count());

        $note = 'Has bookings — keeps 8:00 AM – 12:00 PM. To change this day, use Close this day.';
        $page = $this->calendar(['date' => '2026-12-14'])->assertSee('title="'.$note.'" data-cal-lock', false)->assertSee(OfficeHour::SPECIAL_HOURS_LABEL);
        $this->assertSame(1, substr_count($page->getContent(), 'data-cal-lock'), 'only the booked day is locked');
        $this->assertSame(1, substr_count($page->getContent(), 'data-special-hours'), 'the afternoon follows the office hours');
        $this->calendar(['date' => '2026-12-15'])->assertDontSee('data-special-hours', false)->assertDontSee('data-day-kept-times', false);

        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()]);
        $this->get(route('resident.reservations.schedule', ['date' => '2026-12-14']))->assertOk()
            ->assertSee('8:00 AM – 12:00 PM')->assertSee(OfficeHour::SPECIAL_HOURS_LABEL);
        $this->get(route('resident.reservations.schedule', ['date' => '2026-12-15']))->assertOk()
            ->assertSee('9:00 AM – 11:00 AM')->assertDontSee(OfficeHour::SPECIAL_HOURS_LABEL);
    }

    public function test_same_day_closing_follows_the_kept_times_of_a_locked_day(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $booked = $this->slotOn('2026-12-14', '13:00:00');
        $this->booking($booked);
        $this->save(['afternoon_end' => '15:00'])->assertSessionHasNoErrors();
        BarangaySetting::unguarded(fn () => BarangaySetting::updateOrCreate(['key' => BarangaySetting::SAME_DAY_BOOKING], ['value' => 'before_end:60']));
        $booking = BarangaySetting::sameDayBooking();

        // Kept: 1:00–5:00 PM closes at 4:00 PM. New: 1:00–3:00 PM closes at 2:00 PM.
        $at = fn (string $moment) => CarbonImmutable::parse($moment, 'Asia/Manila');
        $this->assertTrue($booked->fresh()->takesBookingsAt($booking, $at('2026-12-14 15:30:00')));
        $this->assertFalse($booked->fresh()->takesBookingsAt($booking, $at('2026-12-14 16:01:00')));
        $updated = $this->slotOn('2026-12-15', '13:00:00');
        $this->assertTrue($updated->takesBookingsAt($booking, $at('2026-12-15 13:30:00')));
        $this->assertFalse($updated->takesBookingsAt($booking, $at('2026-12-15 14:01:00')));
    }

    public function test_the_activity_log_tells_the_old_and_new_office_hours_and_the_locked_days(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $this->booking($this->slotOn('2026-12-14'));
        $this->booking($this->slotOn('2026-12-14', '13:00:00'));
        $this->booking($this->slotOn('2026-12-16'));
        $this->save(['morning_start' => '09:00', 'afternoon_end' => '16:00'])->assertSessionHasNoErrors();

        $run = AuditLog::where('action', OfficeHoursSessions::AUDIT_ACTION)->latest('id')->first();
        $this->assertSame(['office_hours' => 'Mon–Fri · Morning 8:00–12:00 · Afternoon 1:00–5:00 · 20 per session'], $run->old_values);
        $this->assertSame('Mon–Fri · Morning 9:00–12:00 · Afternoon 1:00–4:00 · 20 per session', $run->new_values['office_hours']);
        $this->assertSame([2, 3], [$run->new_values['locked_days'], $run->new_values['old_times']]);
        $this->get(route('admin.activity-log.index'))->assertOk()
            ->assertSee('Office hours changed from Mon–Fri · Morning 8:00–12:00 · Afternoon 1:00–5:00 · 20 per session to Mon–Fri · Morning 9:00–12:00 · Afternoon 1:00–4:00 · 20 per session. 2 booked days kept their times.');
    }

    /** Mon–Thu only. */
    private function withoutFriday(): array
    {
        return collect([1, 2, 3, 4])->mapWithKeys(fn ($day) => [$day => ['open' => '1', 'morning' => '1', 'afternoon' => '1']])->all();
    }

    public function test_a_booked_session_on_a_removed_day_stays_on_with_special_hours(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $friday = $this->slotOn('2026-12-18', '13:00:00');
        $unbooked = $this->slotOn('2026-12-25', '13:00:00');
        $booking = $this->booking($friday, ReservationStatus::Approved);
        $before = $booking->fresh()->getRawOriginal();
        $notifications = DB::table('notifications')->count();

        $this->save([], $this->withoutFriday())->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($status) => str_contains($status, ' 1 booked session stays on with its old times.') && ! str_contains($status, 'turned off'));

        $this->assertTrue($friday->fresh()->is_active);
        $this->assertSame($before, $booking->fresh()->getRawOriginal());
        $this->assertNull($unbooked->fresh(), 'an unbooked session on a removed day is still removed');
        $this->assertSame(['13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-18'));
        $this->assertSame($notifications, DB::table('notifications')->count(), 'nobody has to be told');
        $this->assertCount(0, app(ScheduleCalendar::class)->needsAction());

        // The same times are still offered on other days, but not on a Friday.
        $page = $this->calendar(['date' => '2026-12-18'])->assertSee('keeps 1:00 PM – 5:00 PM')->assertSee(OfficeHour::SPECIAL_HOURS_LABEL);
        $this->assertSame(1, substr_count($page->getContent(), 'data-cal-lock'));
        $this->calendar(['date' => '2026-12-17'])->assertDontSee('data-special-hours', false);

        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()]);
        $this->get(route('resident.reservations.schedule', ['date' => '2026-12-18']))->assertOk()->assertSee(OfficeHour::SPECIAL_HOURS_LABEL);
        $this->get(route('resident.reservations.schedule', ['date' => '2026-12-17']))->assertOk()->assertDontSee(OfficeHour::SPECIAL_HOURS_LABEL);
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $friday->id])->assertRedirect(route('resident.reservations.confirm'));

        $this->artisan('smartbarangay:sync-office-hours')->assertSuccessful();
        $this->assertTrue($friday->fresh()->is_active);
        $this->assertSame(['13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-18'));
    }

    public function test_a_removed_session_with_only_past_requests_is_turned_off_and_opens_again_when_offered_again(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $friday = $this->slotOn('2026-12-18', '13:00:00');
        $this->booking($friday, ReservationStatus::Cancelled);
        $this->impact([], $this->withoutFriday())->assertNoContent();

        $this->save([], $this->withoutFriday())->assertSessionHasNoErrors();
        $this->assertFalse($friday->fresh()->is_active);
        $run = AuditLog::where('action', OfficeHoursSessions::AUDIT_ACTION)->latest('id')->first();
        $this->assertSame([1, 0, 0], [$run->new_values['turned_off'], $run->new_values['old_times'], $run->new_values['locked_days']]);

        $this->save()->assertSessionHasNoErrors();
        $this->assertTrue($friday->fresh()->is_active);

        // One the admin turned off by hand stays off while the office keeps offering it.
        $friday->fresh()->update(['is_active' => false]);
        $this->save(['capacity' => '15'])->assertSessionHasNoErrors();
        $this->assertFalse($friday->fresh()->is_active);
    }

    public function test_new_office_hours_also_reach_a_closed_day_so_reopening_it_shows_the_right_hours(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $closures = [];
        foreach (['2026-12-14', '2026-12-18'] as $date) {
            $closures[] = $closure = new ScheduleClosure;
            $closure->forceFill(['type' => 'dates', 'start_date' => $date, 'end_date' => $date, 'reason' => 'Holiday', 'created_by' => $this->admin->id])->save();
        }
        $this->save(['morning_start' => '09:00'], $this->withoutFriday())->assertSessionHasNoErrors();
        foreach ($closures as $closure) {
            $this->actingAs($this->admin)->delete(route('admin.schedules.closures.destroy', $closure))->assertSessionHasNoErrors();
        }
        $this->assertSame(['09:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-14'));
        $this->assertSame([], $this->sessionsOn('2026-12-18'));
    }

    public function test_a_session_moved_by_hand_is_left_alone_by_office_hours(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $slot = $this->slotOn('2026-12-14', '13:00:00');
        $this->actingAs($this->admin)->put(route('admin.schedules.update', $slot), ['date' => '2026-12-14', 'start_time' => '10:00', 'end_time' => '11:00',
            'capacity' => '5', 'edit_revision' => app(ConfigurationAudit::class)->revision($slot)])->assertSessionHasNoErrors();
        $this->assertNull($slot->fresh()->source);

        $this->artisan('smartbarangay:sync-office-hours')->assertSuccessful();
        $this->save(['morning_start' => '09:00'])->assertSessionHasNoErrors();
        $this->assertSame(['08:00:00-12:00:00/20', '10:00:00-11:00:00/5/hand'], $this->sessionsOn('2026-12-14'));

        // Changing only the capacity keeps it an office-hours session.
        $tuesday = $this->slotOn('2026-12-15', '13:00:00');
        $this->put(route('admin.schedules.update', $tuesday), ['date' => '2026-12-15', 'start_time' => '13:00', 'end_time' => '17:00',
            'capacity' => '5', 'edit_revision' => app(ConfigurationAudit::class)->revision($tuesday)])->assertSessionHasNoErrors();
        $this->assertSame(Schedule::SOURCE_OFFICE_HOURS, $tuesday->fresh()->source);
    }

    public function test_daily_fill_is_idempotent_and_never_undoes_day_changes(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $monday = Schedule::whereDate('date', '2026-12-14')->where('start_time', '08:00:00')->sole();
        $monday->forceFill(['capacity' => 3, 'is_active' => false])->save();
        Schedule::whereDate('date', '2026-12-15')->where('start_time', '13:00:00')->delete();

        $this->artisan('smartbarangay:sync-office-hours')->expectsOutput('Sessions added: 1')->assertSuccessful();
        $this->artisan('smartbarangay:sync-office-hours')->expectsOutput('Sessions added: 0')->assertSuccessful();
        $this->assertSame([3, false], [$monday->fresh()->capacity, $monday->fresh()->is_active]);
        $this->assertSame(85, Schedule::count());
        // The command has no admin, so it writes no audit row.
        $this->assertSame(1, AuditLog::where('action', OfficeHoursSessions::AUDIT_ACTION)->count());

        // A day later the window has moved on by one day: Feb 9 (a Tuesday) gets its sessions.
        $this->travelTo(CarbonImmutable::parse('2026-12-11 00:30:00', 'Asia/Manila'));
        $this->artisan('smartbarangay:sync-office-hours')->expectsOutput('Sessions added: 2')->assertSuccessful();
        $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2027-02-09'));
    }

    public function test_the_command_runs_daily_early_morning_in_manila(): void
    {
        $event = collect(app(ConsoleSchedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'smartbarangay:sync-office-hours'));
        $this->assertNotNull($event);
        $this->assertSame('30 0 * * *', $event->expression);
        $this->assertSame('Asia/Manila', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_manila_dates_near_midnight_with_a_utc_app_timezone(): void
    {
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        try {
            // 23:59 on Thursday Dec 10 in Manila is 15:59 UTC: both of Thursday's sessions have started.
            $this->travelTo(CarbonImmutable::parse('2026-12-10 23:59:00', 'Asia/Manila'));
            $this->save()->assertSessionHasNoErrors();
            $this->assertSame([], $this->sessionsOn('2026-12-10'));
            $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2026-12-11'));
            $this->assertSame([], $this->sessionsOn('2027-02-09'));

            // 00:01 Friday in Manila (still Thursday in UTC): the window now reaches Feb 9.
            $this->travelTo(CarbonImmutable::parse('2026-12-11 00:01:00', 'Asia/Manila'));
            $this->artisan('smartbarangay:sync-office-hours')->expectsOutput('Sessions added: 2');
            $this->assertSame(['08:00:00-12:00:00/20', '13:00:00-17:00:00/20'], $this->sessionsOn('2027-02-09'));
        } finally {
            date_default_timezone_set(config('app.timezone'));
        }
    }

    // Day panel actions

    public function test_change_capacity_for_this_day_cannot_go_below_bookings(): void
    {
        $this->save()->assertSessionHasNoErrors();
        [$morning, $afternoon] = Schedule::whereDate('date', '2026-12-14')->orderBy('start_time')->get()->all();
        $this->booking($morning);
        $this->booking($morning);
        $this->booking($morning, ReservationStatus::Cancelled);
        $this->calendar(['date' => '2026-12-14'])->assertSee('data-day-capacity', false)->assertSee('At least 2 (booked)')
            ->assertSee('Morning · 8:00 AM – 12:00 PM');

        $url = route('admin.schedules.days.capacity', '2026-12-14');
        $this->actingAs($this->admin)->patch($url, ['capacities' => [$morning->id => 1, $afternoon->id => 9]])
            ->assertSessionHasErrorsIn('dayCapacity', ['capacities.'.$morning->id => 'Capacity cannot be lower than the number of occupying reservations.']);
        $this->assertSame([20, 20], [$morning->fresh()->capacity, $afternoon->fresh()->capacity]);

        $this->actingAs($this->admin)->patch($url, ['capacities' => [$morning->id => 2, $afternoon->id => 9]])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']).'#day-panel')
            ->assertSessionHas('status', 'Capacity saved for this day.');
        $this->assertSame([2, 9], [$morning->fresh()->capacity, $afternoon->fresh()->capacity]);
        $this->assertSame(2, AuditLog::where('action', 'updated_schedule')->count());

        // A slot from another day is not changed through this day.
        $other = Schedule::whereDate('date', '2026-12-15')->orderBy('start_time')->first();
        $this->actingAs($this->admin)->patch($url, ['capacities' => [$other->id => 7]])->assertSessionHasErrorsIn('dayCapacity');
        $this->assertSame(20, $other->fresh()->capacity);
        $this->actingAs($this->admin)->patch(route('admin.schedules.days.capacity', '2026-12-09'), ['capacities' => [$morning->id => 7]])->assertSessionHasErrorsIn('dayCapacity');
    }

    public function test_open_this_day_adds_sessions_on_a_non_office_day(): void
    {
        $this->calendar(['date' => '2026-12-12'])->assertSee('data-day-open-sessions', false)->assertSee('Save your <a href="#office-hours">office hours</a> first.', false);
        $this->actingAs($this->admin)->post(route('admin.schedules.days.sessions', '2026-12-12'), ['sessions' => ['morning']])
            ->assertSessionHasErrorsIn('openSessions', ['sessions' => 'Save your office hours first.']);

        $this->save()->assertSessionHasNoErrors();
        $this->calendar(['date' => '2026-12-14'])->assertDontSee('data-day-open-sessions', false);
        $this->calendar(['date' => '2026-12-12'])->assertSee('data-day-open-sessions', false)->assertSee('Morning · 8:00 AM – 12:00 PM');
        $this->actingAs($this->admin)->post(route('admin.schedules.days.sessions', '2026-12-12'), ['sessions' => ['morning']])
            ->assertRedirect(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-12']).'#day-panel')
            ->assertSessionHas('status', 'This day is open: 1 session added.');
        $this->assertSame(['08:00:00-12:00:00/20/hand'], $this->sessionsOn('2026-12-12'));
        $this->assertSame(1, AuditLog::where('action', 'created_schedule')->count());

        $this->actingAs($this->admin)->post(route('admin.schedules.days.sessions', '2026-12-12'), ['sessions' => ['afternoon']])
            ->assertSessionHasErrorsIn('openSessions', ['sessions' => 'This day already has sessions.']);
        // The nightly fill leaves a hand-opened day alone.
        $this->artisan('smartbarangay:sync-office-hours')->expectsOutput('Sessions added: 0');
        $this->assertSame(['08:00:00-12:00:00/20/hand'], $this->sessionsOn('2026-12-12'));
    }

    public function test_open_this_day_validation(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $closure = new ScheduleClosure;
        $closure->forceFill(['type' => 'dates', 'start_date' => '2026-12-19', 'end_date' => '2026-12-19', 'reason' => 'Fiesta', 'created_by' => $this->admin->id])->save();
        $post = fn (string $date, array $data) => $this->actingAs($this->admin)->post(route('admin.schedules.days.sessions', $date), $data);

        $post('2026-12-19', ['sessions' => ['morning']])->assertSessionHasErrorsIn('openSessions', ['sessions' => 'This day is closed. Reopen it first.']);
        $post('2026-12-09', ['sessions' => ['morning']])->assertSessionHasErrorsIn('openSessions');
        $post('2026-12-13', ['sessions' => []])->assertSessionHasErrorsIn('openSessions', ['sessions']);
        $post('2026-12-13', ['sessions' => ['evening']])->assertSessionHasErrorsIn('openSessions');
        $post('2026-12-13', ['sessions' => ['morning', 'morning']])->assertSessionHasErrorsIn('openSessions');
        $this->actingAs($this->admin)->post('/admin/schedules/days/2026-02-30/sessions', ['sessions' => ['morning']])->assertNotFound();
        $this->assertSame([], $this->sessionsOn('2026-12-13'));
        $this->assertSame([], $this->sessionsOn('2026-12-19'));
    }

    public function test_day_actions_are_admin_only(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $slot = Schedule::whereDate('date', '2026-12-14')->first();
        $this->actingAs($this->resident)->patch(route('admin.schedules.days.capacity', '2026-12-14'), ['capacities' => [$slot->id => 9]])->assertForbidden();
        $this->actingAs($this->resident)->post(route('admin.schedules.days.sessions', '2026-12-12'), ['sessions' => ['morning']])->assertForbidden();
        $this->assertSame(20, $slot->fresh()->capacity);
        $this->assertSame([], $this->sessionsOn('2026-12-12'));
    }

    // Removed tools

    public function test_the_old_generator_and_weekly_tools_are_gone(): void
    {
        $this->assertFalse(Route::has('admin.schedules.generate'));
        $this->assertFalse(class_exists(GenerateSchedulesRequest::class));
        $this->calendar(['date' => '2026-12-14'])->assertOk()
            ->assertDontSee('data-generate-form', false)->assertDontSee('slot_minutes', false)->assertDontSee('data-weekly-form', false)
            ->assertDontSee('data-open-day-form', false)->assertDontSee('id="calendar-tools"', false)->assertDontSee('data-day-generate', false)
            ->assertSee('data-office-hours', false)->assertSee('data-closed-days', false)->assertSee('Close these days');
        $this->actingAs($this->admin)->post(route('admin.schedules.closures.store'), ['type' => 'weekly', 'weekdays' => [0], 'start_date' => '2026-12-13', 'reason' => 'Sundays'])
            ->assertSessionHasErrorsIn('closure', ['type']);
        $this->actingAs($this->admin)->post(route('admin.schedules.closures.store'), ['start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'reason' => 'Christmas'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Closure saved: Dec 24, 2026 – Dec 26, 2026.');
    }

    public function test_the_migration_is_additive_and_reversible(): void
    {
        $this->slot('2026-12-14', '09:00:00', '10:00:00');
        $this->assertTrue(Schema::hasColumns('office_hours', ['id', 'weekday', 'session', 'start_time', 'end_time', 'capacity', 'created_at', 'updated_at']));
        $this->assertTrue(Schema::hasColumn('schedules', 'source'));
        Artisan::call('migrate:rollback', ['--database' => 'sqlite', '--force' => true,
            '--path' => 'database/migrations/2026_12_06_000039_create_office_hours_and_add_schedule_source.php']);
        $this->assertFalse(Schema::hasTable('office_hours') || Schema::hasColumn('schedules', 'source'));
        $this->assertSame(1, Schedule::count(), 'existing schedules are untouched');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->assertTrue(Schema::hasTable('office_hours') && Schema::hasColumn('schedules', 'source'));
    }

    // Resident labels

    public function test_residents_see_session_names_with_times(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $odd = $this->slot('2026-12-12', '09:30:00', '10:30:00');
        $morning = Schedule::whereDate('date', '2026-12-11')->where('start_time', '08:00:00')->sole();

        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()]);
        // Prompt 05: session cards show the session name and its time on separate lines.
        $this->get(route('resident.reservations.schedule', ['date' => '2026-12-11']))->assertOk()
            ->assertSeeInOrder(['Morning', '8:00 AM – 12:00 PM', 'Afternoon', '1:00 PM – 5:00 PM']);
        $this->get(route('resident.reservations.schedule', ['date' => '2026-12-12']))->assertOk()
            ->assertSee('9:30 AM – 10:30 AM')->assertDontSee('<span class="rv-option-title">Morning', false);
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $morning->id])->assertRedirect(route('resident.reservations.confirm'));
        // Prompt 06D: resident pages show the session as "Morning · 8:00 AM – 12:00 PM".
        $this->get(route('resident.reservations.confirm'))->assertOk()->assertSee('Morning · 8:00 AM – 12:00 PM');
        $this->post(route('resident.reservations.store'), ['confirmation_token' => session('reservation_wizard.confirmation_token')])->assertRedirect();
        $reservation = Reservation::sole();
        $this->get(route('resident.reservations.show', $reservation))->assertOk()->assertSee('Morning · 8:00 AM – 12:00 PM');
        $this->assertSame('Morning', $reservation->appointment_session);
        $this->assertSame('9:30 AM – 10:30 AM', $odd->timeLabel());

        // The upcoming item lists approved requests only.
        $reservation->forceFill(['status' => ReservationStatus::Approved])->save();
        $upcoming = collect(app(ResidentAttention::class)->items($this->resident))->firstWhere('key', 'upcoming');
        $this->assertSame('Upcoming appointment: Dec 11, 2026, Morning, 8:00 AM – 12:00 PM', $upcoming->label);
    }

    public function test_reminder_names_the_session_and_keeps_the_time_for_other_slots(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $session = $this->booking(Schedule::whereDate('date', '2026-12-11')->where('start_time', '13:00:00')->sole(), ReservationStatus::Approved);
        $odd = $this->booking($this->slot('2026-12-11', '09:30:00', '10:30:00', 5, Schedule::SOURCE_OFFICE_HOURS), ReservationStatus::Approved);

        app(ScheduledNotifications::class)->residentReminders(CarbonImmutable::now('Asia/Manila'));
        $this->assertSame('Reminder: your Clearance appointment is tomorrow, December 11, 2026, Afternoon, 1:00 PM – 5:00 PM. Your document is still being prepared. You will be notified when it is ready for pickup.',
            $session->user->notifications()->sole()->data['message']);
        $this->assertSame('Reminder: your Clearance appointment is tomorrow, December 11, 2026 at 9:30 AM. Your document is still being prepared. You will be notified when it is ready for pickup.',
            $odd->user->notifications()->sole()->data['message']);
    }

    // Query budgets

    public function test_calendar_and_schedule_step_query_counts_do_not_grow_with_sessions(): void
    {
        $count = function (callable $request): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $request()->assertOk();
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };
        $this->save([], [1 => ['open' => '1', 'morning' => '1']])->assertSessionHasNoErrors();
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()]);
        $wizard = fn () => $this->actingAs($this->resident)->get(route('resident.reservations.schedule'));
        $page = fn () => $this->calendar(['date' => '2026-12-14']);
        [$smallWizard, $smallPage] = [$count($wizard), $count($page)];

        $this->save()->assertSessionHasNoErrors();
        $this->assertSame($smallWizard, $count($wizard));
        $this->assertSame($smallPage, $count($page));
    }
}
