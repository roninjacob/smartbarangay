<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ResidentProfile;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prompt 06G: the admin top-bar smart search (suggestions JSON and the full results page). */
class GlobalSearchTest extends TestCase
{
    private User $admin;

    private User $resident;

    private Service $service;

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:00:00', 'UTC'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Admin Rosa']);
        $this->resident = User::factory()->create(['is_active' => true, 'name' => 'Juan Dela Cruz', 'email' => 'juan.dc@example.test', 'contact_number' => '09171234567']);
        $sitio = new Sitio;
        $sitio->forceFill(['name' => 'Malaking Bato', 'sort_order' => 1, 'is_active' => true])->save();
        $profile = new ResidentProfile;
        $profile->forceFill(['user_id' => $this->resident->id, 'sitio_id' => $sitio->id, 'address_street' => '12 Secret Street'])->save();
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '50.00']);
        $this->schedule = Schedule::create(['date' => '2026-12-20', 'start_time' => '08:00:00', 'end_time' => '12:00:00', 'capacity' => 100]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function reservation(?User $resident = null, ?Service $service = null): Reservation
    {
        return Reservation::create(['user_id' => ($resident ?? $this->resident)->id, 'service_id' => ($service ?? $this->service)->id,
            'schedule_id' => $this->schedule->id, 'status' => 'pending']);
    }

    private function suggest(string $q): array
    {
        return $this->actingAs($this->admin)->getJson(route('admin.search.suggest', ['q' => $q]))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json();
    }

    private function titles(array $json, string $group): array
    {
        return array_column(collect($json['groups'])->firstWhere('key', $group)['items'], 'title');
    }

    public function test_suggestions_are_grouped_limited_to_five_and_link_to_see_all(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->reservation();
            User::factory()->create(['is_active' => true, 'name' => 'Juan Resident '.$i]);
        }

        $json = $this->suggest('juan');
        $this->assertSame(['requests', 'residents', 'pages'], array_column($json['groups'], 'key'));
        $this->assertSame(['Requests', 'Residents', 'Pages & actions'], array_column($json['groups'], 'label'));
        $this->assertCount(5, $this->titles($json, 'requests'));
        $this->assertCount(5, $this->titles($json, 'residents'));
        $this->assertSame(10, $json['total']);
        $this->assertSame(route('admin.search.index', ['q' => 'juan']), $json['see_all_url']);
    }

    public function test_requests_match_number_ticket_resident_and_service(): void
    {
        $first = $this->reservation();
        $other = User::factory()->create(['is_active' => true, 'name' => 'Maria Santos']);
        $second = $this->reservation($other, Service::create(['name' => 'Certificate of Indigency', 'fee_amount' => '0.00']));
        DB::table('qr_tickets')->insert(['reservation_id' => $second->id, 'ticket_code' => 'SBT-7781', 'qr_payload' => '0f1e2d3c-0000-4000-8000-000000000042',
            'generated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(['#'.$first->id.' · Barangay Clearance'], $this->titles($this->suggest('#'.$first->id), 'requests'));
        $this->assertSame(['#'.$second->id.' · Certificate of Indigency'], $this->titles($this->suggest('SBT-77'), 'requests'));
        $this->assertSame(['#'.$second->id.' · Certificate of Indigency'], $this->titles($this->suggest('maria'), 'requests'));
        $this->assertSame(['#'.$second->id.' · Certificate of Indigency'], $this->titles($this->suggest('indigency'), 'requests'));
        $item = collect($this->suggest('SBT-77')['groups'][0]['items'])->sole();
        $this->assertSame(['label' => 'Pending', 'tone' => 'status-pending'], $item['badge']);
        $this->assertSame(route('admin.reservations.show', $second), $item['url']);
        $this->assertStringContainsString('Maria Santos', $item['meta']);
    }

    public function test_residents_match_name_email_and_phone_and_show_only_masked_contact_and_sitio(): void
    {
        foreach (['dela cruz', 'juan.dc@', '1234567'] as $term) {
            $this->assertSame(['Juan Dela Cruz'], $this->titles($this->suggest($term), 'residents'), $term);
        }
        $json = $this->suggest('juan.dc@');
        $item = collect($json['groups'][1]['items'])->sole();
        $this->assertSame('Malaking Bato · 09** *** 4567', $item['meta']);
        $this->assertSame(route('admin.users.show', $this->resident), $item['url']);
        $body = json_encode($json);
        foreach (['09171234567', '12 Secret Street', 'password', 'remember'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        // Admin accounts are never in the Residents group.
        $this->assertSame([], $this->titles($this->suggest('Admin Rosa'), 'residents'));
    }

    public function test_pages_and_actions_match_their_words(): void
    {
        $this->assertContains('Activity log', $this->titles($this->suggest('activity'), 'pages'));
        $this->assertContains('New service', $this->titles($this->suggest('new service'), 'pages'));
        $this->assertSame(['Services & documents', 'New service', 'Sitios', 'Settings'], $this->titles($this->suggest('settings'), 'pages'));
        $this->assertContains('Reservation report', $this->titles($this->suggest('reports'), 'pages'));
        $this->assertContains('Schedules', $this->titles($this->suggest('schedules'), 'pages'));
    }

    public function test_short_or_empty_queries_return_nothing(): void
    {
        $this->reservation();
        foreach (['', ' ', 'j', '#'] as $term) {
            $json = $this->suggest($term);
            $this->assertSame(0, $json['total'], $term);
            $this->assertSame([[], [], []], array_column($json['groups'], 'items'));
        }
        $this->actingAs($this->admin)->get(route('admin.search.index', ['q' => 'j']))->assertOk()->assertSee('Type at least 2 characters');
    }

    public function test_like_wildcards_match_only_themselves(): void
    {
        User::factory()->create(['is_active' => true, 'name' => 'Ana 100% Real']);
        User::factory()->create(['is_active' => true, 'name' => 'Ben_Underscore']);

        $this->assertSame(['Ana 100% Real'], $this->titles($this->suggest('0%'), 'residents'));
        $this->assertSame(['Ben_Underscore'], $this->titles($this->suggest('n_u'), 'residents'));
        $this->assertSame([], $this->titles($this->suggest('%%'), 'residents'));
        $this->assertSame([], $this->titles($this->suggest('__'), 'residents'));
    }

    public function test_long_queries_are_cut_to_100_characters(): void
    {
        $json = $this->suggest(str_repeat('a', 150));
        $this->assertSame(100, mb_strlen($json['term']));
    }

    public function test_names_are_returned_as_data_and_escaped_on_the_results_page(): void
    {
        $evil = User::factory()->create(['is_active' => true, 'name' => '<script>alert(1)</script> Evil']);
        $this->reservation($evil);

        $json = $this->suggest('script');
        $this->assertSame('<script>alert(1)</script> Evil', $this->titles($json, 'residents')[0]);
        $this->actingAs($this->admin)->get(route('admin.search.index', ['q' => 'script']))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Evil', false);
    }

    public function test_only_admins_can_search_and_residents_cannot_see_other_residents(): void
    {
        $this->getJson(route('admin.search.suggest', ['q' => 'juan']))->assertUnauthorized();
        $this->get(route('admin.search.index', ['q' => 'juan']))->assertRedirect(route('login'));
        $other = User::factory()->create(['is_active' => true, 'name' => 'Maria Santos']);
        $this->actingAs($other)->getJson(route('admin.search.suggest', ['q' => 'juan']))->assertForbidden();
        $this->actingAs($other)->get(route('admin.search.index', ['q' => 'juan']))->assertForbidden();
        // Residents have no top-bar search box.
        $this->actingAs($this->resident)->get(route('resident.home'))->assertDontSee('data-global-search', false);
        $this->actingAs($this->admin)->get(route('admin.home'))->assertSee('data-global-search', false)
            ->assertSee(route('admin.search.suggest'), false)->assertSee('role="combobox"', false);
    }

    public function test_suggestions_are_throttled_per_admin_and_never_recorded(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 60; $i++) {
            $this->getJson(route('admin.search.suggest', ['q' => 'ju'.$i]))->assertOk();
        }
        $this->getJson(route('admin.search.suggest', ['q' => 'juan']))->assertStatus(429);
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_see_all_page_paginates_each_group(): void
    {
        $ids = [];
        for ($i = 0; $i < 12; $i++) {
            $ids[] = $this->reservation()->id;
        }

        $this->actingAs($this->admin)->get(route('admin.search.index', ['q' => 'clearance']))->assertOk()
            ->assertSee('Results for “clearance”', false)->assertSee('12 found')->assertSee('#'.$ids[11].' · Barangay Clearance')
            ->assertDontSee('#'.$ids[1].' · Barangay Clearance');
        $this->get(route('admin.search.index', ['q' => 'clearance', 'requests_page' => 2]))->assertOk()
            ->assertSee('#'.$ids[1].' · Barangay Clearance')->assertDontSee('#'.$ids[11].' · Barangay Clearance');
        $this->get(route('admin.search.index', ['q' => 'zzzz-nothing']))->assertOk()->assertSee('No matches');
    }

    public function test_a_suggestion_request_uses_a_small_fixed_number_of_queries(): void
    {
        $this->actingAs($this->admin);
        $count = function (int $rows) {
            for ($i = 0; $i < $rows; $i++) {
                $this->reservation(User::factory()->create(['is_active' => true, 'name' => 'Juan Copy '.$i]));
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(route('admin.search.suggest', ['q' => 'juan']))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count(1), $count(8));
    }
}
