<?php

namespace Tests\Feature;

use App\Enums\SameDayBookingRule;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BarangaySetting;
use App\Models\OfficeHour;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\ScheduleAvailability;
use App\Services\ScheduleCalendar;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The admin setting for when booking a session of today closes (Philippine time). */
class SameDayBookingTest extends TestCase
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
        $this->at('07:00:00');
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
        foreach ([OfficeHour::MORNING => ['08:00:00', '12:00:00'], OfficeHour::AFTERNOON => ['13:00:00', '17:00:00']] as $session => [$start, $end]) {
            (new OfficeHour)->forceFill(['weekday' => 4, 'session' => $session, 'start_time' => $start, 'end_time' => $end, 'capacity' => 20])->save();
        }
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    /** Thursday, December 10, 2026 unless another date is given. */
    private function at(string $time, string $date = '2026-12-10'): void
    {
        $this->travelTo(CarbonImmutable::parse($date.' '.$time, 'Asia/Manila'));
    }

    private function slot(string $date = '2026-12-10', string $start = '08:00', string $end = '12:00'): Schedule
    {
        return Schedule::create(['date' => $date, 'start_time' => $start.':00', 'end_time' => $end.':00', 'capacity' => 20, 'is_active' => true]);
    }

    private function rule(string $stored): void
    {
        BarangaySetting::query()->where('key', BarangaySetting::SAME_DAY_BOOKING)->delete();
        (new BarangaySetting)->forceFill(['key' => BarangaySetting::SAME_DAY_BOOKING, 'value' => $stored])->save();
    }

    private function save(string $rule, mixed $minutes = null, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->admin)->put(route('admin.schedules.same-day-booking.update'), ['same_day_rule' => $rule, 'same_day_minutes' => $minutes]);
    }

    private function startWizard(): void
    {
        $this->actingAs($this->resident)->post(route('resident.reservations.service'), ['service_id' => $this->service->id]);
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])->assertRedirect(route('resident.reservations.schedule'));
    }

    private function choose(Schedule $slot): TestResponse
    {
        return $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $slot->id]);
    }

    private function submit(): TestResponse
    {
        return $this->post(route('resident.reservations.store'), ['confirmation_token' => session('reservation_wizard.confirmation_token')]);
    }

    /** @return array<string, array{?string, string, string}> saved rule, last open second, first closed second for an 8:00–12:00 session */
    public static function cutoffs(): array
    {
        return [
            'nothing saved' => [null, '07:59:59', '08:00:00'],
            'when it starts' => ['session_start:0', '07:59:59', '08:00:00'],
            '30 minutes before it starts' => ['before_start:30', '07:29:59', '07:30:00'],
            '60 minutes before it ends' => ['before_end:60', '10:59:59', '11:00:00'],
            '30 minutes before it ends' => ['before_end:30', '11:29:59', '11:30:00'],
            'saved before the 30-minute minimum' => ['before_end:0', '11:29:59', '11:30:00'],
            'longer than this session' => ['before_end:300', '07:59:59', '08:00:00'],
            'unreadable value' => ['something', '07:59:59', '08:00:00'],
        ];
    }

    #[DataProvider('cutoffs')]
    public function test_every_place_uses_the_same_closing_time(?string $stored, string $open, string $closed): void
    {
        $stored === null ?: $this->rule($stored);
        $slot = $this->slot();
        $tomorrow = $this->slot('2026-12-11');
        $availability = app(ScheduleAvailability::class);
        foreach ([[$open, true], [$closed, false]] as [$time, $expected]) {
            $this->at($time);
            $now = $availability->now();
            $this->assertSame($expected, $availability->acceptsBooking($slot));
            $this->assertSame($expected, $availability->slot($slot)['status'] === 'available');
            $this->assertSame($expected ? 'available' : 'past', $availability->days($now, $now)['2026-12-10']['status']);
            $this->assertSame($expected ? 'Available' : 'Booking closed', app(ScheduleCalendar::class)->month($now)['days']['2026-12-10']['label']);
            $ids = Schedule::openForBooking(BarangaySetting::sameDayBooking(), $now, $now->addDays(60))->orderBy('id')->pluck('id')->all();
            $this->assertSame($expected ? [$slot->id, $tomorrow->id] : [$tomorrow->id], $ids);
        }
    }

    #[DataProvider('cutoffs')]
    public function test_a_session_picked_before_the_cutoff_cannot_be_submitted_after_it(?string $stored, string $open, string $closed): void
    {
        $stored === null ?: $this->rule($stored);
        $slot = $this->slot();
        $this->at($open);
        $this->startWizard();
        $this->choose($slot)->assertRedirect(route('resident.reservations.confirm'));
        $this->at($closed);
        $this->submit()->assertRedirect(route('resident.reservations.schedule'))->assertSessionHasErrors(['reservation' => SameDayBooking::CLOSED_MESSAGE]);
        $this->assertSame(0, Reservation::count());
        $this->assertNull(session('reservation_wizard.schedule_id'));
        $this->choose($slot)->assertSessionHasErrors(['reservation' => SameDayBooking::CLOSED_MESSAGE]);
    }

    public function test_a_request_before_the_cutoff_is_accepted_during_the_session(): void
    {
        $this->rule('before_end:60');
        $slot = $this->slot();
        $this->at('10:59:00');
        $this->startWizard();
        $this->get(route('resident.reservations.schedule'))->assertOk()->assertSee('data-same-day-note', false)->assertSee(SameDayBooking::PREPARE_NOTE);
        $this->choose($slot)->assertRedirect(route('resident.reservations.confirm'));
        $this->submit()->assertRedirect(route('resident.home'));
        $this->assertSame($slot->id, Reservation::sole()->schedule_id);
    }

    public function test_a_setting_changed_while_the_resident_confirms_is_used(): void
    {
        $slot = $this->slot();
        $this->startWizard();
        $this->choose($slot)->assertRedirect(route('resident.reservations.confirm'));
        $this->rule('before_start:120');
        $this->submit()->assertSessionHasErrors(['reservation' => SameDayBooking::CLOSED_MESSAGE]);
        $this->assertSame(0, Reservation::count());
    }

    public function test_closed_sessions_are_hidden_and_the_next_day_is_suggested(): void
    {
        $this->rule('before_start:30');
        $morning = $this->slot();
        $afternoon = $this->slot('2026-12-10', '13:00', '17:00');
        $this->slot('2026-12-14');
        $this->at('09:00:00');
        $this->startWizard();
        $today = fn () => $this->get(route('resident.reservations.schedule', ['date' => '2026-12-10']))->assertOk();
        $today()->assertDontSee('data-rc-session="'.$morning->id.'"', false)->assertSee('data-rc-session="'.$afternoon->id.'"', false)
            ->assertDontSee('data-today-closed', false)->assertDontSee('data-same-day-note', false);

        $this->at('12:30:00');
        $this->flushSession(); // the jump in time signs the resident out
        $this->startWizard();
        $today()->assertDontSee('data-rc-session', false)->assertSee('Booking for today has closed. Please choose another day.')
            ->assertSee('Thursday, December 10, 2026: Unavailable, today, selected')->assertSee('data-today-closed', false)
            ->assertSee('Monday, December 14, 2026</a>', false);
        $this->assertSame('2026-12-14', $this->get(route('resident.reservations.schedule'))->viewData('picker')['selected']['key']);
    }

    public function test_the_suggestion_looks_past_the_end_of_the_month(): void
    {
        $this->slot('2026-12-31');
        $this->slot('2027-01-04');
        $this->at('08:00:00', '2026-12-31');
        $this->startWizard();
        $this->get(route('resident.reservations.schedule'))->assertOk()->assertSee('Monday, January 4, 2027</a>', false)->assertSee('month=2027-01&amp;date=2027-01-04', false);
    }

    public function test_the_rule_stays_inside_the_philippine_day(): void
    {
        $this->rule('before_start:480');
        $availability = app(ScheduleAvailability::class);
        $slot = $this->slot('2026-12-11', '07:00', '11:00');
        // 11:59 PM the night before is still 3:59 PM in UTC; the session is tomorrow, so it can be booked.
        $this->at('23:59:59');
        $this->assertTrue($availability->acceptsBooking($slot));
        $this->assertCount(1, Schedule::acceptingBookings(BarangaySetting::sameDayBooking(), $availability->now())->get());
        $this->at('00:00:00', '2026-12-11');
        $this->assertFalse($availability->acceptsBooking($slot));
        $this->assertCount(0, Schedule::acceptingBookings(BarangaySetting::sameDayBooking(), $availability->now())->get());

        // A limit that passes midnight must not wrap around to the morning.
        $late = $this->slot('2026-12-11', '20:00', '22:00');
        $this->at('17:00:00', '2026-12-11');
        $this->assertFalse($availability->acceptsBooking($late));
        $this->assertCount(0, Schedule::acceptingBookings(BarangaySetting::sameDayBooking(), $availability->now())->get());
    }

    public function test_the_dashboard_setup_warning_follows_the_closing_time(): void
    {
        $this->slot();
        $this->at('09:00:00');
        $missing = fn () => collect((new AdminAttention)->items(true))->contains('key', 'setup_schedule');
        $this->assertTrue($missing());
        $this->rule('before_end:60');
        $this->assertFalse($missing());
        $this->at('11:00:00');
        $this->assertTrue($missing());
        $this->slot('2026-12-11');
        $this->assertFalse($missing());
    }

    public function test_the_admin_card_saves_previews_and_logs_old_and_new(): void
    {
        $page = fn () => $this->actingAs($this->admin)->get(route('admin.schedules.calendar'))->assertOk();
        $page()->assertSee('Same-day booking')->assertSee('Booking for today closes when the session starts.')->assertSeeInOrder(['Morning', 'Closes at 8:00 AM', 'Afternoon', 'Closes at 1:00 PM']);
        $this->save('session_start')->assertSessionHasNoErrors();
        $this->assertSame(0, AuditLog::count(), 'The default was already in effect.');

        $this->save('before_start', 30)->assertRedirect(route('admin.schedules.calendar').'#same-day-booking')->assertSessionHas('status', 'Saved. Booking for today closes 30 minutes before the session starts.');
        $page()->assertSeeInOrder(['Closes at 7:30 AM', 'Closes at 12:30 PM']);
        $this->save('before_end', 90)->assertSessionHasNoErrors();
        $page()->assertSeeInOrder(['Closes at 10:30 AM', 'Closes at 3:30 PM']);
        $this->save('before_end', 90);
        $logs = AuditLog::where('action', 'updated_same_day_booking')->orderBy('id')->get();
        $this->assertSame([['When the session starts', '30 minutes before the session starts'], ['30 minutes before the session starts', '1 hour 30 minutes before the session ends']],
            $logs->map(fn (AuditLog $log) => [$log->old_values['booking_closes'], $log->new_values['booking_closes']])->all());
        $this->get(route('admin.activity-log.index'))->assertOk()->assertSee('Same-day booking changed')
            ->assertSee('Booking for today now closes 1 hour 30 minutes before the session ends (before: 30 minutes before the session starts).');
        $this->assertSame(1, BarangaySetting::count());
    }

    /** @return array<string, array{mixed, mixed, string}> */
    public static function invalid(): array
    {
        $range = 'Enter whole minutes from 0 to 480 (8 hours).';

        return ['no rule' => [null, 30, 'Choose when booking for today closes.'], 'unknown rule' => ['later', 30, 'Choose when booking for today closes.'],
            'no minutes' => ['before_start', null, 'Enter how many minutes before.'], 'negative' => ['before_start', -1, $range],
            'under 30 before the end' => ['before_end', 29, 'Enter whole minutes from 30 to 480 (8 hours). At least 30 minutes so residents have time to come.'],
            'too many' => ['before_start', 481, $range], 'not whole' => ['before_start', '1.5', $range],
            'longer than a session' => ['before_end', 241, 'The Morning session is only 4 hours long. Enter 240 minutes or less, or choose "Before the session starts".']];
    }

    #[DataProvider('invalid')]
    public function test_wrong_values_are_explained(mixed $rule, mixed $minutes, string $message): void
    {
        $this->from(route('admin.schedules.calendar'));
        $response = $this->actingAs($this->admin)->put(route('admin.schedules.same-day-booking.update'), ['same_day_rule' => $rule, 'same_day_minutes' => $minutes]);
        $this->assertSame($message, $response->assertRedirect(route('admin.schedules.calendar'))->getSession()->get('errors')->sameDay->first());
        $this->assertSame(0, BarangaySetting::count());
        $this->get(route('admin.schedules.calendar'))->assertSee($message);
    }

    public function test_the_limits_themselves_are_accepted(): void
    {
        foreach ([['before_start', 0], ['before_start', 480], ['before_end', 30], ['before_end', 240]] as [$rule, $minutes]) {
            $this->save($rule, $minutes)->assertSessionHasNoErrors();
            $this->assertSame([SameDayBookingRule::from($rule), $minutes], [BarangaySetting::sameDayBooking()->rule, BarangaySetting::sameDayBooking()->minutes]);
        }
    }

    public function test_under_an_hour_before_the_end_is_allowed_with_a_warning(): void
    {
        $warning = 'data-same-day-warning >'.SameDayBooking::SHORT_NOTICE_WARNING;
        $page = fn () => preg_replace('/\s+>/', ' >', $this->actingAs($this->admin)->get(route('admin.schedules.calendar'))->assertOk()->assertSee(SameDayBooking::MIN_BEFORE_END_NOTE)->getContent());
        foreach ([['session_start', null, false, 0], ['before_start', 30, false, 0], ['before_end', 30, true, 30], ['before_end', 59, true, 30], ['before_end', 60, false, 30]] as [$rule, $minutes, $shown, $minimum]) {
            $this->save($rule, $minutes)->assertSessionHasNoErrors();
            $this->assertSame($shown, str_contains($page(), $warning), $rule.' '.$minutes);
            $this->assertStringContainsString('name="same_day_minutes" type="number" min="'.$minimum.'"', $page());
        }
    }

    public function test_a_session_shorter_than_the_minimum_needs_another_choice(): void
    {
        OfficeHour::query()->where('session', OfficeHour::MORNING)->update(['end_time' => '08:20:00']);
        $this->assertSame('The Morning session is only 20 minutes long. Choose "Before the session starts".',
            $this->save('before_end', 30)->getSession()->get('errors')->sameDay->first());
    }

    public function test_residents_are_told_when_a_session_closes_within_the_hour(): void
    {
        $this->rule('before_end:30');
        $morning = $this->slot();
        $this->slot('2026-12-10', '13:00', '17:00');
        $this->slot('2026-12-11');
        $this->at('10:30:00');
        $this->startWizard();
        $page = fn (string $date = '2026-12-10') => $this->get(route('resident.reservations.schedule', ['date' => $date]))->assertOk();
        $page()->assertDontSee('data-closing-soon', false);
        $this->at('10:31:00');
        $note = 'Closes at 11:30 AM — less than 1 hour from now. If you can\'t make it today, choose another day.';
        $this->assertSame(1, substr_count($page()->assertSeeInOrder(['data-rc-session="'.$morning->id.'"', 'data-closing-soon'], false)->assertSee($note)->getContent(), 'data-closing-soon'));
        $page('2026-12-11')->assertDontSee('data-closing-soon', false);
        $this->at('11:30:00');
        $this->flushSession(); // the jump in time signs the resident out
        $this->startWizard();
        $page()->assertDontSee('data-closing-soon', false)->assertDontSee('data-rc-session="'.$morning->id.'"', false);

        $this->rule('session_start:0');
        $this->at('12:01:00');
        $this->flushSession();
        $this->startWizard();
        $page()->assertSee('Closes at 1:00 PM — less than 1 hour from now.');
    }

    public function test_only_admins_can_change_it(): void
    {
        $this->put(route('admin.schedules.same-day-booking.update'), ['same_day_rule' => 'before_start', 'same_day_minutes' => 30])->assertRedirect(route('login'));
        $this->save('before_start', 30, $this->resident)->assertForbidden();
        $this->assertSame(0, BarangaySetting::count());
    }
}
