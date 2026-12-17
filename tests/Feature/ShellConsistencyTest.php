<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prompt 06B-3: page titles use the sidebar names, the avatar menu holds the account links, and destructive forms use the shared confirm dialog. */
class ShellConsistencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));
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

    private function resident(array $attributes = []): User
    {
        // A fixed name: a random one can contain an apostrophe, which the page escapes (06H flaky-test fix).
        return User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Liza Mendoza', ...$attributes]);
    }

    /** Every sidebar link that opens its own page, as [label, route name]. */
    private function navPages(string $role): array
    {
        $pages = [];
        foreach (config('navigation.'.$role) as $items) {
            foreach ($items as $item) {
                foreach ($item['children'] ?? [$item] as $entry) {
                    if (isset($entry['route'])) {
                        $pages[] = [$entry['label'], $entry['route']];
                    }
                }
            }
        }

        return $pages;
    }

    public function test_every_admin_page_title_and_heading_matches_its_sidebar_label(): void
    {
        $this->actingAs($this->admin());
        foreach ($this->navPages('admin') as [$label, $route]) {
            $this->get(route($route))->assertOk()
                ->assertSee('<title>'.e($label).' · Barangay Calayo</title>', false)
                ->assertSee('<h1>'.e($label).'</h1>', false);
        }
    }

    public function test_every_resident_page_title_and_heading_matches_its_sidebar_label(): void
    {
        $this->actingAs($this->resident());
        foreach ($this->navPages('resident') as [$label, $route]) {
            $this->get(route($route))->assertOk()
                ->assertSee('<title>'.e($label).' · Barangay Calayo</title>', false)
                ->assertSee('<h1>'.e($label).'</h1>', false);
        }
    }

    public function test_resident_details_is_titled_with_the_name_under_residents(): void
    {
        $resident = $this->resident(['name' => 'Liza Calayo']);
        $this->actingAs($this->admin())->get(route('admin.users.show', $resident))->assertOk()
            ->assertSee('<title>Liza Calayo · Barangay Calayo</title>', false)
            ->assertSee('<h1>Liza Calayo</h1>', false)
            ->assertSee('<li><a href="'.route('admin.users.index').'">Residents</a></li>', false)
            ->assertSee('Resident · Account #'.$resident->id);
    }

    public function test_avatar_menu_holds_the_account_links_for_both_roles_and_the_sidebar_does_not(): void
    {
        foreach ([UserRole::Admin, UserRole::Resident] as $role) {
            $user = $role === UserRole::Admin ? $this->admin() : $this->resident();
            $html = $this->actingAs($user)->get(route($role->value.'.home'))->assertOk()->getContent();

            // Prompt 06D: residents also open it from the Account tab of the bottom bar.
            $menus = $role === UserRole::Admin ? 2 : 3;
            $this->assertSame($menus, substr_count($html, 'data-account-menu-button'), 'topbar avatar, sidebar card and resident Account tab');
            $this->assertSame($menus, preg_match_all('#<div class="dropdown-menu app-account-dropdown[^"]*">.*?</form>#s', $html, $menus));
            foreach ($menus[0] as $menu) {
                foreach ([route($role->value.'.profile.edit'), route($role->value.'.settings.edit'), route('home'), route('logout')] as $url) {
                    $this->assertStringContainsString('"'.$url.'"', $menu);
                }
                $this->assertStringContainsString('Profile / Account Settings', $menu);
                $this->assertStringContainsString('Public website', $menu);
            }
            $this->assertSame(1, preg_match('#<nav class="app-navigation".*?</nav>#s', $html, $nav));
            foreach (['.settings.edit', '.profile.edit'] as $suffix) {
                $this->assertStringNotContainsString('href="'.route($role->value.$suffix).'"', $nav[0]);
            }
            $this->assertStringNotContainsString(route('logout'), $nav[0]);
            auth()->logout();
        }
    }

    public function test_deactivate_and_reactivate_use_the_shared_confirm_dialog_with_the_same_fields(): void
    {
        $admin = $this->admin();
        $resident = $this->resident();
        $this->actingAs($admin)->get(route('admin.users.show', $resident))->assertOk()
            ->assertSee('data-confirm="Deactivate '.$resident->name.'?"', false)
            ->assertSee('data-confirm-action="Deactivate account"', false)
            ->assertSee('name="expected_is_active" value="1"', false)->assertSee('name="is_active" value="0"', false)
            ->assertSee('class="btn btn-sm btn-danger"', false)
            ->assertDontSee('id="confirm-account-access"', false);

        $resident->forceFill(['is_active' => false])->save();
        $this->get(route('admin.users.show', $resident))->assertOk()
            ->assertSee('data-confirm="Activate '.$resident->name.'?"', false)
            ->assertSee('data-confirm-tone="primary"', false)
            ->assertSee('name="is_active" value="1"', false);
    }

    public function test_close_day_opens_from_a_button_and_confirms_in_the_shared_dialog(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.schedules.calendar', ['month' => '2026-12', 'date' => '2026-12-14']))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<details class="admin-cal-expand" data-day-close-toggle\s*>\s*<summary class="btn btn-sm btn-secondary">.*?Close this day</summary>#s', $html));
        $this->assertSame(1, preg_match('#<form [^>]*data-day-close\s+data-impact="[^"]+"\s+data-impact-confirm="Close Monday, December 14\?"[^>]*data-impact-action="Close this day">#s', $html));
        $this->assertStringContainsString('name="reason"', $html);
        $this->assertStringContainsString('data-confirm-dialog', $html);
    }
}
