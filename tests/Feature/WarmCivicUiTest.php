<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\ReportingExclusions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/** Prompt 06B-2: the shared UI of docs/design/direction-d.html: toasts, the confirm dialog, the theme switch and report charts. */
class WarmCivicUiTest extends TestCase
{
    private User $admin;

    private string $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        $this->manifest = tempnam(sys_get_temp_dir(), 'sb-ui-');
        config(['reporting.manifest' => $this->manifest]);
        file_put_contents($this->manifest, json_encode(['version' => 1, 'reviewed' => true,
            'binding' => app(ReportingExclusions::class)->binding(), 'excluded_reservations' => []]));
        $this->travelTo(Carbon::parse('2026-12-07 01:00:00', 'UTC'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        @unlink($this->manifest);
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    public function test_a_success_flash_is_a_status_toast(): void
    {
        $this->actingAs($this->admin)->withSession(['status' => 'Service saved.'])->get(route('admin.home'))->assertOk()
            ->assertSee('<div class="ui-toasts" id="ui-toasts"', false)
            ->assertSee('class="ui-toast is-success" role="status" data-toast', false)
            ->assertSee('<b>Done</b><small>Service saved.</small>', false)
            ->assertDontSee('data-toast-persist', false);
    }

    public function test_a_validation_error_is_an_alert_toast_that_stays_until_closed(): void
    {
        $this->actingAs($this->admin)->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['name' => 'The name field is required.']))])->get(route('admin.home'))->assertOk()
            ->assertSee('class="ui-toast is-error" role="alert" data-toast  data-toast-persist', false)
            ->assertSee('<b>Not saved</b><small>The name field is required.</small>', false)
            ->assertSee('data-toast-close aria-label="Close notification"', false);
    }

    public function test_no_toast_is_rendered_without_a_flash(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()->assertDontSee('class="ui-toast ', false);
    }

    public function test_the_confirm_dialog_is_an_accessible_native_dialog(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()
            ->assertSee('<dialog class="ui-confirm" id="ui-confirm" aria-labelledby="ui-confirm-title" aria-describedby="ui-confirm-detail" data-confirm-dialog>', false)
            ->assertSee('<form method="dialog" class="ui-confirm-body">', false)
            ->assertSee('value="cancel" data-confirm-cancel>Go back</button>', false)
            ->assertSee('value="confirm" data-confirm-accept>Confirm</button>', false);
    }

    public function test_the_theme_switch_reflects_and_saves_the_account_preference(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('data-theme-save-url="'.route('admin.settings.update').'"', false)
            ->assertSee('aria-pressed="false" aria-label="Dark mode"', false);
    }

    public function test_reservation_report_draws_its_charts_from_report_data(): void
    {
        $resident = User::factory()->create(['is_active' => true]);
        $schedule = Schedule::create(['date' => '2026-12-07', 'start_time' => '08:00:00', 'end_time' => '12:00:00', 'capacity' => 20]);
        $clearance = Service::create(['name' => 'Barangay Clearance']);
        $residency = Service::create(['name' => 'Certificate of Residency']);
        foreach ([[$clearance, 'completed'], [$clearance, 'pending'], [$residency, 'pending']] as [$service, $status]) {
            Reservation::create(['user_id' => $resident->id, 'service_id' => $service->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        }

        $html = $this->actingAs($this->admin)->get(route('admin.reports.reservations'))->assertOk()
            ->assertSee('Dec 7 was the busiest day: 3 requests')
            ->assertSee('Barangay Clearance is the most requested service')
            ->assertSee('67% of these requests are Pending')
            ->assertSee('Total Requests Submitted')
            ->getContent();

        $this->assertSame(3, substr_count($html, 'class="chart" viewBox'));
        $this->assertSame(2, substr_count($html, '<circle class="seg"'));
        $this->assertStringContainsString('<title>Dec 7: 3 requests</title>', $html);
        $this->assertStringContainsString('<b>2 · 67%</b>', $html);
    }

    public function test_empty_report_periods_show_empty_states_instead_of_charts(): void
    {
        $this->actingAs($this->admin)->get(route('admin.reports.reservations'))->assertOk()
            ->assertSee('No submissions in this period.')->assertSee('No services to rank in this period.')
            ->assertDontSee('class="chart"', false);
    }
}
