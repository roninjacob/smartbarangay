<?php

namespace Tests\Feature;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\ResidentProfile;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use App\Services\ResidentIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 03e: plain report wording, clean addresses and the Sitios page; 06F-2: reports include every record. */
class ReportsSitiosAddressTest extends TestCase
{
    private User $admin;

    private ?string $temporaryStorage = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 03:00:00', 'UTC'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        if ($this->temporaryStorage !== null) {
            @unlink($this->temporaryStorage.'/app/private/reporting/exclusions.json');
            foreach (['/app/private/reporting', '/app/private', '/app', ''] as $folder) {
                @rmdir($this->temporaryStorage.$folder);
            }
        }
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function sitio(string $name, int $order = 0, bool $active = true): Sitio
    {
        $sitio = new Sitio;
        $sitio->forceFill(['name' => $name, 'sort_order' => $order, 'is_active' => $active])->save();

        return $sitio;
    }

    private function reservation(): Reservation
    {
        $resident = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $service = Service::firstOrCreate(['name' => 'Report Service'], ['fee_amount' => '0.00']);
        $schedule = Schedule::whereDate('date', '2026-12-01')->first()
            ?? Schedule::create(['date' => '2026-12-01', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 50]);

        return Reservation::create(['user_id' => $resident->id, 'service_id' => $service->id, 'schedule_id' => $schedule->id, 'status' => 'pending'])->refresh();
    }

    // 1. Reports always include every record (06F-2: the exclusions manifest was removed)

    private const OLD_UNAVAILABLE = 'Reservation reports are unavailable until the reviewed reporting configuration is verified. Contact the system administrator.';

    public static function reportPages(): array
    {
        return [
            'reservations' => ['reservations', 'Reservation Report', 'Requests submitted in this period, by status. Times are Philippine time.'],
            'collections' => ['collections', 'Collections', 'Payments recorded at the barangay hall in this period.'],
            'checkins' => ['checkins', 'Recorded Check-ins', 'Residents whose arrival was confirmed by an admin in this period.'],
            'documents' => ['documents', 'Finalized PDFs', 'Certificates finalized in this period.'],
        ];
    }

    /** Writes a file at the old manifest location inside a temporary storage folder, never the project's storage. */
    private function oldManifestFile(string $contents): string
    {
        $storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sb-06f2-'.bin2hex(random_bytes(6));
        $this->temporaryStorage = $storage;
        $this->app->useStoragePath($storage);
        $path = storage_path('app/private/reporting/exclusions.json');
        mkdir(dirname($path), 0700, true);
        file_put_contents($path, $contents);

        return $path;
    }

    #[DataProvider('reportPages')]
    public function test_reports_render_with_plain_headings_and_include_every_record(string $kind, string $heading, string $description): void
    {
        $this->reservation();
        $this->actingAs($this->admin)->get(route('admin.reports.'.$kind))->assertOk()
            ->assertViewHas('report', fn ($report) => is_array($report) && ! array_key_exists('excluded', $report))
            ->assertSee($heading)->assertSee($description)->assertSee('All recorded requests are included.')
            ->assertDontSee(self::OLD_UNAVAILABLE)->assertDontSee('acceptance fixtures')->assertDontSee('excluded from this report');
    }

    public static function oldManifestContents(): array
    {
        return ['not json' => ['{not json'], 'old reviewed list' => ['reviewed'], 'empty' => ['']];
    }

    #[DataProvider('oldManifestContents')]
    public function test_a_file_at_the_old_manifest_path_is_ignored_by_every_report_and_csv(string $contents): void
    {
        $first = $this->reservation();
        $second = $this->reservation();
        if ($contents === 'reviewed') {
            $contents = json_encode(['version' => 1, 'reviewed' => true, 'binding' => ['database' => 'other-server'],
                'excluded_reservations' => [['reservation_id' => $first->id, 'user_id' => $first->user_id, 'service_id' => $first->service_id,
                    'schedule_id' => $first->schedule_id, 'created_at' => $first->getRawOriginal('created_at')]]]);
        }
        $path = $this->oldManifestFile($contents);
        $this->assertStringNotContainsString(base_path('storage'), $path);

        $this->actingAs($this->admin)->get(route('admin.reports.reservations'))->assertOk()
            ->assertViewHas('report', fn ($report) => $report['total'] === 2)->assertDontSee(self::OLD_UNAVAILABLE);
        foreach (['collections', 'checkins', 'documents'] as $kind) {
            $this->actingAs($this->admin)->get(route('admin.reports.'.$kind))->assertOk()
                ->assertViewHas('report', fn ($report) => is_array($report))->assertDontSee(self::OLD_UNAVAILABLE);
        }
        $response = $this->get(route('admin.reports.reservations.export', ['period' => 'month']))->assertOk()
            ->assertHeader('X-Report-Scope', 'All recorded requests are included.');
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Request #'.$first->id, $csv);
        $this->assertStringContainsString('Request #'.$second->id, $csv);
        $this->assertSame($contents, file_get_contents($path));
    }

    public function test_reporting_check_states_that_all_records_are_included(): void
    {
        $this->reservation();
        $this->artisan('smartbarangay:reporting-check')
            ->expectsOutputToContain('All records are included.')
            ->expectsOutputToContain('Schema: PASS')
            ->expectsOutputToContain('reservations: PASS')
            ->doesntExpectOutputToContain('manifest')
            ->assertSuccessful();
    }

    // 3. One clean address

    public static function duplicateStreets(): array
    {
        return [['Sito. Hulo', 'Hulo', true], ['sitio hulo', 'Hulo', true], ['Purok Hulo', 'Hulo', true], ['  HULO. ', 'Hulo', true],
            ['Sitio Hulo', 'Sitio Hulo', true], ['Coastal Road', 'Hulo', false], ['Hulo Street', 'Hulo', false], [null, 'Hulo', false], ['', 'Hulo', false]];
    }

    #[DataProvider('duplicateStreets')]
    public function test_street_duplicates_sitio(?string $street, string $sitio, bool $expected): void
    {
        $this->assertSame($expected, ResidentIdentity::streetDuplicatesSitio($street, $sitio));
    }

    public function test_address_leaves_out_a_street_that_repeats_the_sitio(): void
    {
        $hulo = $this->sitio('Hulo');
        $profile = new ResidentProfile;
        $profile->forceFill(['house_unit_number' => '12', 'address_street' => 'Sito. Hulo', 'sitio_id' => $hulo->id]);
        $this->assertSame('12, Hulo, Barangay Calayo, Nasugbu, Batangas', ResidentIdentity::address($profile));
        $profile->address_street = 'Coastal Road';
        $this->assertSame('12, Coastal Road, Hulo, Barangay Calayo, Nasugbu, Batangas', ResidentIdentity::address($profile));
        // Legacy (no sitio): the typed text is kept as before, even when it looks the same.
        $legacy = new ResidentProfile;
        $legacy->forceFill(['address_street' => 'Purok Uno', 'address_zone_purok' => 'Uno']);
        $this->assertSame('Purok Uno, Uno, Barangay Calayo, Nasugbu, Batangas', ResidentIdentity::address($legacy));
    }

    private function residentWithSitio(Sitio $sitio, string $street, string $storedAddress): User
    {
        $user = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'address' => $storedAddress]);
        $user->profile()->make()->forceFill(['address_street' => $street, 'sitio_id' => $sitio->id])->save();

        return $user->fresh();
    }

    public function test_recompute_command_is_a_dry_run_by_default_and_execute_changes_only_the_address(): void
    {
        $hulo = $this->sitio('Hulo');
        $stale = $this->residentWithSitio($hulo, 'Sito. Hulo', 'Sito. Hulo, Hulo, Barangay Calayo, Nasugbu, Batangas');
        $this->residentWithSitio($hulo, 'Coastal Road', 'Coastal Road, Hulo, Barangay Calayo, Nasugbu, Batangas');
        $updatedAt = $stale->getRawOriginal('updated_at');
        $reservation = $stale->reservations()->create(['service_id' => Service::create(['name' => 'S', 'fee_amount' => '0.00'])->id,
            'schedule_id' => Schedule::create(['date' => '2026-12-02', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5])->id, 'status' => 'pending']);
        $reservation->forceFill(['resident_snapshot' => ['resident_address' => $stale->address]])->save();

        $this->artisan('smartbarangay:recompute-addresses')
            ->expectsOutput('Residents with a sitio checked: 2')
            ->expectsOutput('Addresses that would change: 1')
            ->doesntExpectOutputToContain('Hulo')->assertSuccessful();
        $this->assertSame('Sito. Hulo, Hulo, Barangay Calayo, Nasugbu, Batangas', $stale->fresh()->address);

        $this->artisan('smartbarangay:recompute-addresses', ['--execute' => true])
            ->expectsOutput('Addresses updated: 1')->assertSuccessful();
        $stale->refresh();
        $this->assertSame('Hulo, Barangay Calayo, Nasugbu, Batangas', $stale->address);
        $this->assertSame($updatedAt, $stale->getRawOriginal('updated_at'));
        $this->assertSame(ResidencyStatus::Approved, $stale->residency_status);
        $this->assertSame('Sito. Hulo, Hulo, Barangay Calayo, Nasugbu, Batangas', $reservation->fresh()->resident_snapshot['resident_address']);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_profile_hints_that_a_duplicate_street_can_be_left_blank(): void
    {
        $hulo = $this->sitio('Hulo');
        $resident = $this->residentWithSitio($hulo, 'Sito. Hulo', 'Hulo, Barangay Calayo, Nasugbu, Batangas');
        $resident->forceFill(['first_name' => 'Maria', 'last_name' => 'Synthetic'])->save();
        $this->actingAs($resident)->get(route('resident.profile.edit'))->assertOk()
            ->assertSee('Your sitio is already part of your address. You can leave Street / landmark blank.');
        $resident->profile->forceFill(['address_street' => 'Coastal Road'])->save();
        $this->get(route('resident.profile.edit'))->assertOk()->assertDontSee('data-street-duplicates-sitio', false);
    }

    // 4. Admin resident page

    public function test_admin_resident_page_shows_one_address_then_its_parts(): void
    {
        $hulo = $this->sitio('Hulo');
        $withSitio = $this->residentWithSitio($hulo, 'Coastal Road', 'Coastal Road, Hulo, Barangay Calayo, Nasugbu, Batangas');
        $withSitio->profile->forceFill(['address_zone_purok' => 'Old Purok'])->save();
        $this->actingAs($this->admin)->get(route('admin.users.show', $withSitio))->assertOk()
            ->assertSeeInOrder(['Address', 'Coastal Road, Hulo, Barangay Calayo, Nasugbu, Batangas', 'Sitio', 'Hulo', 'House / unit number', 'Street / landmark', 'Coastal Road'])
            ->assertDontSee('Zone / Purok (typed before sitios)')->assertDontSee('Recorded address');

        $legacy = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true, 'address' => 'Old Street, Purok Dos, Barangay Calayo, Nasugbu, Batangas']);
        $legacy->profile()->make()->forceFill(['address_street' => 'Old Street', 'address_zone_purok' => 'Purok Dos'])->save();
        $this->get(route('admin.users.show', $legacy))->assertOk()
            ->assertSee('Not set (typed: Old Street, Purok Dos)')->assertSee('Zone / Purok (typed before sitios)');
    }

    // 5. Sitios page

    public function test_sitios_are_alphabetical_everywhere_and_the_old_sort_order_is_ignored(): void
    {
        // The legacy sort_order values contradict the alphabetical order on purpose.
        $mabini = $this->sitio('mabini', 1);
        $this->sitio('Centro', 2);
        $this->sitio('aplaya', 3);
        $this->sitio('Bagong Silang', 4);
        $alphabetical = ['aplaya', 'Bagong Silang', 'Centro', 'mabini'];
        $this->assertSame($alphabetical, Sitio::ordered()->pluck('name')->all());

        $this->actingAs($this->admin)->get(route('admin.sitios.index'))->assertOk()->assertSeeInOrder($alphabetical);
        $this->get(route('admin.users.index'))->assertOk()->assertSeeInOrder(['All sitios', ...$alphabetical]);
        auth()->logout();
        $this->get(route('register'))->assertOk()->assertSeeInOrder($alphabetical);
        $resident = $this->residentWithSitio($mabini, 'Coastal Road', 'Coastal Road, mabini, Barangay Calayo, Nasugbu, Batangas');
        $resident->forceFill(['first_name' => 'Maria', 'last_name' => 'Synthetic'])->save();
        $this->actingAs($resident)->get(route('resident.profile.edit'))->assertOk()->assertSeeInOrder($alphabetical);
    }

    public function test_new_sitios_need_no_sort_value_and_take_their_alphabetical_place(): void
    {
        $this->sitio('Ilaya', 7);
        $this->actingAs($this->admin)->post(route('admin.sitios.store'), ['name' => 'Bagong Silang'])->assertSessionHasNoErrors();
        $this->assertSame(['Bagong Silang', 'Ilaya'], Sitio::ordered()->pluck('name')->all());
        $this->assertSame(0, Sitio::where('name', 'Bagong Silang')->value('sort_order'));
    }

    public function test_changes_need_confirmation_and_the_page_explains_them(): void
    {
        $used = $this->sitio('Hulo', 1);
        $unused = $this->sitio('Ilaya', 2);
        $this->residentWithSitio($used, 'Coastal Road', 'x');
        $this->actingAs($this->admin)->get(route('admin.sitios.index'))->assertOk()
            // 06C-2: shorter page subtitle; the old footer note is now the disabled Delete button's hint.
            ->assertSee('The sitios residents choose for their address.')
            ->assertSee('This updates the address of 1 resident. Existing requests and certificates keep their original address.')
            ->assertSee('Residents already in this sitio keep it. It is no longer offered to new residents.')
            ->assertSee('Used by 1 resident — deactivate instead')
            ->assertSee('Delete sitio Ilaya')->assertDontSee('Delete sitio Hulo')->assertDontSee('In use')
            ->assertDontSee('Move up')->assertDontSee('Move down')
            ->assertSee(route('admin.users.index', ['sitio' => $used->id]), false)
            ->assertDontSee('Jump to section')->assertDontSee('name="sort_order"', false);

        $this->patch(route('admin.sitios.update', $used), ['name' => 'Hulo Proper'])->assertSessionHasErrors('confirm_rename');
        $this->patch(route('admin.sitios.status', $used), ['is_active' => '0'])->assertSessionHasErrors('confirm_status');
        $this->delete(route('admin.sitios.destroy', $unused))->assertSessionHasErrors('confirm_delete');
        $this->assertSame('Hulo', $used->fresh()->name);
        $this->assertTrue($used->fresh()->is_active);
        $this->assertNotNull($unused->fresh());

        $this->delete(route('admin.sitios.destroy', $used), ['confirm_delete' => '1'])
            ->assertSessionHasErrors(['sitio' => 'Residents use this sitio. Deactivate it instead.']);
        $this->delete(route('admin.sitios.destroy', $unused), ['confirm_delete' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($unused->fresh());
    }

    public function test_the_move_route_is_gone(): void
    {
        $sitio = $this->sitio('Ilaya');
        $this->assertFalse(Route::has('admin.sitios.move'));
        $this->actingAs($this->admin)->patch('/admin/sitios/'.$sitio->id.'/move', ['direction' => 'up'])->assertNotFound();
    }
}
