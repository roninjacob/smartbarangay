<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 06H audit: every list, report and dashboard area says something useful when there is no data yet. */
class EmptyStatesTest extends TestCase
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

    public static function adminPages(): array
    {
        return [
            'requests' => ['admin.reservations.index', []],
            'residents' => ['admin.users.index', []],
            'services' => ['admin.services.index', []],
            'sitios' => ['admin.sitios.index', []],
            'schedules list' => ['admin.schedules.index', []],
            'notifications' => ['admin.notifications.index', []],
            'activity log' => ['admin.activity-log.index', []],
            'search results' => ['admin.search.index', ['q' => 'zzqx']],
            'reservations report' => ['admin.reports.reservations', []],
            'collections report' => ['admin.reports.collections', []],
            'check-ins report' => ['admin.reports.checkins', []],
            'documents report' => ['admin.reports.documents', []],
            'dashboard' => ['admin.home', []],
        ];
    }

    #[DataProvider('adminPages')]
    public function test_admin_pages_show_an_empty_state(string $route, array $query): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'email_verified_at' => now()]);
        $html = $this->actingAs($admin)->get(route($route, $query))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="[^"]*\b(ui-empty|rc-empty|al-empty|gs-empty|nt-empty)\b/', $html, $route.' has no empty state.');
    }

    public static function residentPages(): array
    {
        return [
            'my requests' => ['resident.reservations.index'],
            'qr tickets' => ['resident.qr-tickets.index'],
            'notifications' => ['resident.notifications.index'],
            'home' => ['resident.home'],
        ];
    }

    #[DataProvider('residentPages')]
    public function test_resident_pages_show_an_empty_state(string $route): void
    {
        $resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'email_verified_at' => now()]);
        $html = $this->actingAs($resident)->get(route($route))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="[^"]*\b(ui-empty|rc-empty|rq-empty|nt-empty)\b/', $html, $route.' has no empty state.');
    }
}
