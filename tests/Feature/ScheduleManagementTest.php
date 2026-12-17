<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Single sessions are managed only in the calendar's day panel; the old "All sessions" list and form are gone. */
class ScheduleManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array',
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-10-19 08:00:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    public static function removedEndpoints(): array
    {
        return [
            ['GET', '/admin/schedules'], ['GET', '/admin/schedules/create'], ['POST', '/admin/schedules'],
            ['GET', '/admin/schedules/1/edit'], ['PUT', '/admin/schedules/1'], ['DELETE', '/admin/schedules/1'],
        ];
    }

    #[DataProvider('removedEndpoints')]
    public function test_the_all_sessions_page_and_its_routes_are_gone(string $method, string $path): void
    {
        $schedule = $this->schedule();
        $before = $schedule->fresh()->getRawOriginal();
        $this->actingAs($this->user())->call($method, $path, ['date' => '2026-10-25', 'start_time' => '08:00', 'end_time' => '09:00', 'capacity' => 1])->assertNotFound();
        $this->assertSame($before, $schedule->fresh()->getRawOriginal());
        foreach (['index', 'create', 'store', 'edit', 'update', 'destroy'] as $name) {
            $this->assertFalse(Route::has('admin.schedules.'.$name), $name);
        }
        $this->get(route('admin.schedules.calendar'))->assertOk()->assertDontSee('All sessions')->assertDontSee('data-all-sessions', false);
    }

    public function test_turning_a_session_on_or_off_keeps_guest_role_verification_and_inactive_protection(): void
    {
        $schedule = $this->schedule();
        $path = route('admin.schedules.status', $schedule);
        $data = ['is_active' => false];
        $this->patch($path, $data)->assertRedirect(route('login'));
        $this->actingAs($this->user(UserRole::Resident))->patch($path, $data)->assertForbidden();
        $admin = $this->user();
        $admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($admin)->patch($path, $data)->assertRedirect(route('verification.notice'));
        $admin->forceFill(['email_verified_at' => now(), 'is_active' => false])->save();
        $this->actingAs($admin)->patch($path, $data)->assertRedirect(route('login'));
        $this->assertTrue($schedule->fresh()->is_active);
    }

    public function test_admin_turns_a_session_off_and_on_and_returns_to_its_day(): void
    {
        $schedule = $this->schedule();
        $day = route('admin.schedules.calendar', ['month' => '2026-10', 'date' => '2026-10-20']).'#day-panel';
        $this->actingAs($this->user());
        foreach ([false, false, true, false] as $active) {
            $this->patch(route('admin.schedules.status', $schedule), ['is_active' => $active, 'capacity' => 999])
                ->assertRedirect($day)->assertSessionHas('status', $active ? 'Session turned on.' : 'Session turned off. Residents can no longer choose it.');
            $this->assertSame([$active, 10], [$schedule->fresh()->is_active, $schedule->fresh()->capacity]);
        }
        $this->get($day)->assertOk()->assertSee('data-session-state="off"', false)->assertSee('Turn on 8:00 AM');
        foreach ([[], ['is_active' => 'wrong'], ['is_active' => 2]] as $data) {
            $this->patch(route('admin.schedules.status', $schedule), $data)->assertSessionHasErrors('is_active');
        }
        $this->patch('/admin/schedules/999/status', ['is_active' => false])->assertNotFound();
    }

    public function test_a_started_session_cannot_be_turned_on(): void
    {
        $this->travelTo(Carbon::parse('2026-10-20 08:00:00', 'Asia/Manila'));
        $started = $this->schedule(['is_active' => false]);
        $this->actingAs($this->user())->patch(route('admin.schedules.status', $started), ['is_active' => true])->assertSessionHasErrors('is_active');
        $this->assertFalse($started->fresh()->is_active);
        $this->get(route('admin.schedules.calendar', ['date' => '2026-10-20']))->assertOk()->assertDontSee('Turn on 8:00 AM');
    }

    public function test_status_changes_require_csrf(): void
    {
        $schedule = $this->schedule();
        $this->actingAs($this->user());
        $this->app['env'] = 'local';
        $this->patch(route('admin.schedules.status', $schedule), ['is_active' => false])->assertStatus(419);
        $this->assertTrue($schedule->fresh()->is_active);
    }

    /** Sessions made by hand on the old page (source = null, any times) stay and work in the day panel. */
    public function test_hand_made_sessions_still_show_and_work_in_the_day_panel(): void
    {
        $free = $this->schedule(['start_time' => '10:30:00', 'end_time' => '11:15:00']);
        $booked = $this->schedule(['start_time' => '14:00:00', 'end_time' => '15:00:00']);
        $this->assertNull($free->fresh()->source);
        $resident = $this->user(UserRole::Resident);
        $request = Reservation::create(['user_id' => $resident->id, 'service_id' => Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '0.00'])->id, 'schedule_id' => $booked->id]);

        $day = route('admin.schedules.calendar', ['month' => '2026-10', 'date' => '2026-10-20']);
        $this->actingAs($this->user())->get($day)->assertOk()->assertSee('10:30 AM – 11:15 AM')->assertSee('2:00 PM – 3:00 PM')
            ->assertSee('2 open')->assertSee('data-booking="'.$request->id.'"', false)->assertSee($resident->name)
            ->assertSee('name="capacities['.$free->id.']"', false)->assertSee('name="capacities['.$booked->id.']"', false)
            ->assertSee(Schedule::bookedLockMessage(1));

        $this->patch(route('admin.schedules.days.capacity', '2026-10-20'), ['capacities' => [$free->id => 3, $booked->id => 10]])->assertSessionHasNoErrors();
        $this->patch(route('admin.schedules.status', $free), ['is_active' => '0'])->assertSessionHasNoErrors();
        $this->patch(route('admin.schedules.status', $booked), ['is_active' => '0'])->assertSessionHasErrors('is_active');
        $this->assertSame([3, false, true], [$free->fresh()->capacity, $free->fresh()->is_active, $booked->fresh()->is_active]);
        $this->assertSame(ReservationStatus::Pending, $request->fresh()->status);
        $this->get($day)->assertSee('1 open · 1 off');
    }

    private function schedule(array $overrides = []): Schedule
    {
        return Schedule::create(array_replace(['date' => '2026-10-20', 'start_time' => '08:00:00', 'end_time' => '09:00:00', 'capacity' => 10], $overrides))->refresh();
    }

    private function user(UserRole $role = UserRole::Admin): User
    {
        $user = User::factory()->make();
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }
}
