<?php

namespace Tests\Feature;

use App\Enums\AvailabilityStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prompt 06A-2: navigation groups per role, current-page state, shared ui components and the logo files. */
class UiFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    private function resident(): User
    {
        return User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
    }

    /** The sidebar <nav> only, so links elsewhere on the page do not count. */
    private function sidebar(string $html): string
    {
        $this->assertSame(1, preg_match('#<nav class="app-navigation".*?</nav>#s', $html, $match));

        return $match[0];
    }

    public function test_admin_sidebar_has_the_four_groups_and_links_every_existing_destination(): void
    {
        $nav = $this->sidebar($this->actingAs($this->admin())->get(route('admin.home'))->assertOk()->getContent());

        foreach (['Daily work', 'Settings', 'Insights', 'System'] as $group) {
            $this->assertStringContainsString('<p class="app-nav-heading">'.$group.'</p>', $nav);
        }
        foreach ([
            'admin.home', 'admin.reservations.index', 'admin.schedules.calendar', 'admin.users.index',
            'admin.services.index', 'admin.sitios.index', 'admin.reports.reservations', 'admin.reports.collections',
            'admin.reports.checkins', 'admin.reports.documents', 'admin.reservation-logs.index',
            'admin.qr-verification.index', 'admin.iot-dashboard.index',
        ] as $routeName) {
            $this->assertStringContainsString('href="'.route($routeName).'"', $nav, $routeName);
        }
        // Prompt 06C removed the Office hours entry; office hours stay reachable on the schedules page.
        $this->assertStringNotContainsString('#office-hours', $nav);
        $this->assertStringNotContainsString('/resident', $nav);
    }

    public function test_resident_sidebar_and_bottom_bar_never_link_to_admin_pages(): void
    {
        $html = $this->actingAs($this->resident())->get(route('resident.home'))->assertOk()->getContent();
        $nav = $this->sidebar($html);

        $this->assertStringNotContainsString('/admin', $nav);
        foreach (['Daily work', 'Insights', 'System'] as $adminGroup) {
            $this->assertStringNotContainsString($adminGroup, $nav);
        }
        foreach (['resident.home', 'resident.reservations.create', 'resident.reservations.index', 'resident.qr-tickets.index'] as $routeName) {
            $this->assertStringContainsString('href="'.route($routeName).'"', $nav, $routeName);
        }
        // Prompt 06D: Request Status merged into My Requests; its old URL only redirects.
        $this->assertStringNotContainsString('href="'.route('resident.request-status.index').'"', $nav);
        $this->assertSame(1, preg_match('#<nav class="resident-mobile-nav".*?</nav>#s', $html, $bottom));
        $this->assertStringNotContainsString('/admin', $bottom[0]);
        foreach (['Home', 'My Requests', 'QR tickets', 'Account'] as $label) {
            $this->assertStringContainsString('<span>'.$label.'</span>', $bottom[0]);
        }
    }

    public function test_current_page_is_marked_with_aria_current_and_office_hours_never_is(): void
    {
        $admin = $this->admin();

        $nav = $this->sidebar($this->actingAs($admin)->get(route('admin.reservations.index'))->assertOk()->getContent());
        $this->assertSame(1, substr_count($nav, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.reservations.index'), '#').'" class="app-nav-link is-current"\s+aria-current="page"#', $nav);

        $nav = $this->sidebar($this->get(route('admin.schedules.calendar'))->assertOk()->getContent());
        $this->assertSame(1, substr_count($nav, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.schedules.calendar'), '#').'" class="app-nav-link is-current"#', $nav);
        $this->assertDoesNotMatchRegularExpression('#office-hours" class="app-nav-link is-current"#', $nav);
    }

    public function test_reports_submenu_opens_on_a_report_page_and_marks_only_that_report(): void
    {
        $this->actingAs($this->admin());

        $nav = $this->sidebar($this->get(route('admin.reports.collections'))->assertOk()->getContent());
        $this->assertStringContainsString('<details class="app-nav-submenu"  open >', $nav);
        $this->assertSame(1, substr_count($nav, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.reports.collections'), '#').'" class="app-nav-link app-nav-child is-current"\s+aria-current="page"#', $nav);

        $nav = $this->sidebar($this->get(route('admin.home'))->assertOk()->getContent());
        $this->assertStringNotContainsString(' open >', $nav);
    }

    public function test_shell_has_the_brand_wordmark_rail_toggle_and_keeps_the_bell(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.home'))->assertOk()->getContent();

        $this->assertStringContainsString('<span class="sb-wordmark-smart">Smart</span><span class="sb-wordmark-gold">Barangay</span>', $html);
        $this->assertStringContainsString('Barangay Calayo · Nasugbu', $html);
        $this->assertStringContainsString('data-app-rail-toggle aria-controls="app-sidebar" aria-expanded="true"', $html);
        $this->assertStringContainsString('id="notification-bell"', $html);
        $this->assertStringContainsString('data-theme-toggle', $html);
    }

    public function test_status_badge_renders_every_reservation_status_with_label_icon_and_class(): void
    {
        foreach (ReservationStatus::cases() as $status) {
            $html = Blade::render('<x-ui.status-badge :status="$status"/>', ['status' => $status]);

            $this->assertStringContainsString('class="ui-badge reservation-status ui-status-badge status-'.$status->value.'"', $html);
            $this->assertMatchesRegularExpression('#</svg>\s*'.preg_quote(e($status->label()), '#').'</span>#', $html);
            $this->assertStringContainsString('<svg class="app-icon"', $html);
        }
    }

    public function test_availability_badge_renders_each_bookable_state_with_its_label(): void
    {
        foreach ([AvailabilityStatus::Available, AvailabilityStatus::FewLeft, AvailabilityStatus::Full, AvailabilityStatus::Closed] as $status) {
            $html = Blade::render('<x-ui.availability-badge :status="$status"/>', ['status' => $status]);

            $this->assertStringContainsString('ui-availability is-'.$status->value, $html);
            $this->assertStringContainsString($status->label().'</span>', $html);
        }
    }

    public function test_empty_state_and_button_components_render_their_props(): void
    {
        $empty = Blade::render('<x-ui.empty-state title="No sitios yet" icon="pin"><p>Add one.</p></x-ui.empty-state>');
        $this->assertStringContainsString('class="ui-empty"', $empty);
        $this->assertStringContainsString('<h3 class="ui-empty-title">No sitios yet</h3>', $empty);

        $loading = Blade::render('<x-ui.button loading>Saving</x-ui.button>');
        $this->assertStringContainsString('disabled', $loading);
        $this->assertStringContainsString('aria-busy="true"', $loading);

        $link = Blade::render('<x-ui.button variant="secondary" href="/x">Back</x-ui.button>');
        $this->assertStringContainsString('<a class="btn btn-secondary" href="/x">Back</a>', $link);
    }

    public function test_logo_files_exist_are_svg_and_are_referenced(): void
    {
        foreach (['smartbarangay-mark.svg', 'smartbarangay-mark-dark.svg', 'smartbarangay-mark-mono.svg'] as $file) {
            $path = public_path('images/'.$file);
            $this->assertFileExists($path);
            $svg = file_get_contents($path);
            $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"', $svg);
            $this->assertNotFalse(simplexml_load_string($svg), $file.' is not well-formed');
        }

        $this->get(route('home'))->assertOk()->assertSee('href="'.asset('images/smartbarangay-mark.svg').'?v=', false);
        $this->get(route('login'))->assertOk()->assertSee('images/smartbarangay-mark.svg');
    }
}
