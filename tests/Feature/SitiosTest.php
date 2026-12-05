<?php

namespace Tests\Feature;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\DocumentField;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use App\Services\AccountNotifications;
use App\Services\ReservationDocumentInformation;
use App\Services\ResidentIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SitiosTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    private function signIn(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function sitio(string $name, bool $active = true, int $order = 0): Sitio
    {
        $sitio = new Sitio;
        $sitio->forceFill(['name' => $name, 'is_active' => $active, 'sort_order' => $order])->save();

        return $sitio;
    }

    private function identity(array $changes = []): array
    {
        return array_replace(['first_name' => 'Maria', 'last_name' => 'Synthetic', 'birthdate' => '2000-01-01',
            'contact_number' => '09171234567', 'house_unit_number' => '12'], $changes);
    }

    private function register(array $changes = [])
    {
        return $this->post(route('register.store'), [...$this->identity($changes), 'email' => 'maria@example.test',
            'password' => 'Resident123!', 'password_confirmation' => 'Resident123!', 'privacy_consent' => '1']);
    }

    private function resident(?Sitio $sitio, ResidencyStatus $status = ResidencyStatus::Approved, array $profile = []): User
    {
        $this->register(['address_street' => 'Coastal Road', 'sitio_id' => $sitio?->id, ...$profile])->assertSessionHasNoErrors();
        auth()->logout();
        $user = User::where('email', 'maria@example.test')->sole();
        $user->forceFill(['email_verified_at' => now(), 'residency_status' => $status, 'residency_revision' => 1])->save();

        return $user->fresh();
    }

    // Migration

    public function test_migration_is_reversible(): void
    {
        $this->assertTrue(Schema::hasTable('sitios'));
        $this->assertTrue(Schema::hasColumn('resident_profiles', 'sitio_id'));
        $this->assertTrue(Schema::hasColumn('users', 'privacy_consented_at'));
        // Prompt 03: a later migration exists, so roll back this one by its path instead of "the last step".
        Artisan::call('migrate:rollback', ['--database' => 'sqlite', '--force' => true,
            '--path' => 'database/migrations/2026_12_04_000037_create_sitios_and_add_resident_sitio_and_privacy_consent.php']);
        $this->assertFalse(Schema::hasTable('sitios'));
        $this->assertFalse(Schema::hasColumn('resident_profiles', 'sitio_id'));
        $this->assertFalse(Schema::hasColumn('users', 'privacy_consented_at'));
        $this->assertTrue(Schema::hasColumn('resident_profiles', 'address_zone_purok'), 'existing columns are untouched');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->assertTrue(Schema::hasTable('sitios'));
    }

    // Admin Settings > Sitios

    public function test_admin_adds_renames_deactivates_and_deletes_unused_sitios_with_audit(): void
    {
        $this->signIn($this->admin)->get(route('admin.sitios.index'))->assertOk()->assertSee('No sitios yet');
        $this->post(route('admin.sitios.store'), ['name' => '  Sitio   Ilaya '])->assertSessionHasNoErrors();
        $sitio = Sitio::sole();
        $this->assertSame('Sitio Ilaya', $sitio->name);
        $this->assertTrue($sitio->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'created_sitio', 'target_id' => $sitio->id, 'user_id' => $this->admin->id]);

        $this->post(route('admin.sitios.store'), ['name' => 'SITIO ILAYA'])->assertSessionHasErrors(['name' => 'A sitio with this name already exists.']);
        $this->post(route('admin.sitios.store'), ['name' => str_repeat('a', 81)])->assertSessionHasErrors('name');
        $this->assertSame(1, Sitio::count());

        $this->patch(route('admin.sitios.update', $sitio), ['name' => 'Sitio Ilaya Proper', 'confirm_rename' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('Sitio Ilaya Proper', $sitio->fresh()->name);
        $this->patch(route('admin.sitios.status', $sitio), ['is_active' => '0', 'confirm_status' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($sitio->fresh()->is_active);
        $this->assertSame(2, AuditLog::where('action', 'updated_sitio')->where('target_id', $sitio->id)->count());

        $this->delete(route('admin.sitios.destroy', $sitio), ['confirm_delete' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, Sitio::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'deleted_sitio', 'target_id' => $sitio->id]);
    }

    public function test_used_sitio_cannot_be_deleted_and_the_page_says_deactivate_instead(): void
    {
        $sitio = $this->sitio('Sitio Ilaya');
        $this->resident($sitio);
        $this->signIn($this->admin)->get(route('admin.sitios.index'))->assertOk()->assertSee('1 resident')->assertSee('A sitio that residents use cannot be deleted.')
            ->assertDontSee('Delete sitio Sitio Ilaya');
        $this->delete(route('admin.sitios.destroy', $sitio), ['confirm_delete' => '1'])->assertSessionHasErrors(['sitio' => 'Residents use this sitio. Deactivate it instead.']);
        $this->assertNotNull($sitio->fresh());
    }

    public function test_sitio_settings_are_admin_only(): void
    {
        $sitio = $this->sitio('Sitio Ilaya');
        $resident = $this->resident($sitio);
        $this->get(route('admin.sitios.index'))->assertRedirect(route('login'));
        $this->signIn($resident)->get(route('admin.sitios.index'))->assertForbidden();
        $this->post(route('admin.sitios.store'), ['name' => 'Sneaky'])->assertForbidden();
        $this->patch(route('admin.sitios.update', $sitio), ['name' => 'Renamed'])->assertForbidden();
        $this->delete(route('admin.sitios.destroy', $sitio), ['confirm_delete' => '1'])->assertForbidden();
        $this->assertSame('Sitio Ilaya', $sitio->fresh()->name);
    }

    public function test_rename_recomputes_address_without_touching_residency_or_snapshots(): void
    {
        $sitio = $this->sitio('Sitio Ilaya');
        $resident = $this->resident($sitio);
        $this->assertSame('12, Coastal Road, Sitio Ilaya, Barangay Calayo, Nasugbu, Batangas', $resident->address);
        $service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
        $schedule = Schedule::create(['date' => '2026-11-25', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5]);
        $reservation = $resident->reservations()->create(['service_id' => $service->id, 'schedule_id' => $schedule->id, 'status' => 'pending']);
        $reservation->forceFill(['resident_snapshot' => app(ReservationDocumentInformation::class)->profile($resident)])->save();
        $snapshot = $reservation->fresh()->resident_snapshot;
        $this->assertSame('Sitio Ilaya', $snapshot['resident_sitio']);

        $this->signIn($this->admin)->patch(route('admin.sitios.update', $sitio), ['name' => 'Sitio Ilaya Proper', 'confirm_rename' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($status) => str_contains($status, 'The address of 1 resident was updated'));

        $resident->refresh();
        $this->assertSame('12, Coastal Road, Sitio Ilaya Proper, Barangay Calayo, Nasugbu, Batangas', $resident->address);
        $this->assertSame(ResidencyStatus::Approved, $resident->residency_status);
        $this->assertSame(1, $resident->residency_revision);
        $this->assertSame($snapshot, Reservation::find($reservation->id)->resident_snapshot);
        $this->assertSame(0, $resident->notifications()->count());
        $this->assertSame(0, AuditLog::where('action', 'residency_profile_changed')->where('target_id', $resident->id)->count());
    }

    // Register and profile

    public function test_registration_requires_an_active_sitio_and_makes_street_optional(): void
    {
        $ilaya = $this->sitio('Sitio Ilaya');
        $closed = $this->sitio('Sitio Closed', false);
        $this->get(route('register'))->assertOk()->assertSee('name="sitio_id"', false)->assertSee('Sitio Ilaya')
            ->assertDontSee('Sitio Closed')->assertSee('Street / landmark')->assertDontSee('name="address_zone_purok"', false);

        $this->register()->assertSessionHasErrors('sitio_id');
        $this->register(['sitio_id' => $closed->id])->assertSessionHasErrors('sitio_id');
        $this->assertSame(0, User::where('email', 'maria@example.test')->count());

        $this->register(['sitio_id' => $ilaya->id])->assertSessionHasNoErrors()->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'maria@example.test')->sole();
        $this->assertSame($ilaya->id, $user->profile->sitio_id);
        $this->assertSame('12, Sitio Ilaya, Barangay Calayo, Nasugbu, Batangas', $user->address);
        $this->assertNotNull($user->privacy_consented_at);
    }

    public function test_without_active_sitios_registration_keeps_the_typed_address(): void
    {
        $this->sitio('Sitio Closed', false);
        $this->get(route('register'))->assertOk()->assertDontSee('name="sitio_id"', false)
            ->assertSee('Street / Sitio / Purok')->assertSee('name="address_zone_purok"', false);
        $this->register()->assertSessionHasErrors('address_street');
        $this->register(['address_street' => 'Coastal Road', 'address_zone_purok' => 'Purok 1'])->assertSessionHasNoErrors();
        $user = User::where('email', 'maria@example.test')->sole();
        $this->assertNull($user->profile->sitio_id);
        $this->assertSame('12, Coastal Road, Purok 1, Barangay Calayo, Nasugbu, Batangas', $user->address);
    }

    public function test_a_resident_keeps_a_deactivated_sitio_but_cannot_choose_another_inactive_one(): void
    {
        $kept = $this->sitio('Sitio Old');
        $this->sitio('Sitio Ilaya');
        $other = $this->sitio('Sitio Closed', false);
        $resident = $this->resident($kept);
        $kept->forceFill(['is_active' => false])->save();

        $this->signIn($resident)->get(route('resident.profile.edit'))->assertOk()->assertSee('Sitio Old (no longer offered)')->assertDontSee('Sitio Closed');
        $this->put(route('resident.profile.update'), $this->identity(['address_street' => 'Coastal Road', 'sitio_id' => $kept->id, 'contact_number' => '09181234567']))
            ->assertSessionHasNoErrors();
        $this->assertSame($kept->id, $resident->profile()->value('sitio_id'));
        $this->put(route('resident.profile.update'), $this->identity(['address_street' => 'Coastal Road', 'sitio_id' => $other->id]))->assertSessionHasErrors('sitio_id');
        $this->assertSame($kept->id, $resident->profile()->value('sitio_id'));
    }

    // Residency rules

    public function test_moving_to_another_sitio_resets_an_approved_residency_with_notifications(): void
    {
        $ilaya = $this->sitio('Sitio Ilaya');
        $ibaba = $this->sitio('Sitio Ibaba');
        $resident = $this->resident($ilaya);
        $this->signIn($resident)->put(route('resident.profile.update'), $this->identity(['address_street' => 'Coastal Road', 'sitio_id' => $ibaba->id]))
            ->assertSessionHasNoErrors();
        $resident->refresh();
        $this->assertSame(ResidencyStatus::Pending, $resident->residency_status);
        $this->assertSame(1, $resident->notifications()->where('type', AccountNotifications::RESIDENT_RESIDENCY_RESET)->count());
        $this->assertSame(1, $this->admin->notifications()->where('type', AccountNotifications::ADMIN_RESIDENT_REVIEW)->count());
        $log = AuditLog::where('action', 'residency_profile_changed')->where('target_id', $resident->id)->latest('id')->first();
        $this->assertSame('Sitio Ilaya', $log->old_values['fields']['sitio_id']);
        $this->assertSame('Sitio Ibaba', $log->new_values['fields']['sitio_id']);
    }

    public function test_choosing_a_sitio_for_the_first_time_is_audited_but_does_not_reset(): void
    {
        $resident = $this->resident(null, ResidencyStatus::Approved, ['address_zone_purok' => 'Purok Uno']);
        $ilaya = $this->sitio('Sitio Ilaya');
        $this->signIn($resident)->put(route('resident.profile.update'), $this->identity(['address_street' => 'Coastal Road', 'sitio_id' => $ilaya->id]))
            ->assertSessionHasNoErrors();
        $resident->refresh();
        $this->assertSame(ResidencyStatus::Approved, $resident->residency_status);
        $this->assertSame($ilaya->id, $resident->profile->sitio_id);
        $this->assertSame('12, Coastal Road, Sitio Ilaya, Barangay Calayo, Nasugbu, Batangas', $resident->address);
        $this->assertSame(0, $resident->notifications()->count());
        $this->assertSame(0, $this->admin->notifications()->count());
        $log = AuditLog::where('action', 'residency_profile_changed')->where('target_id', $resident->id)->sole();
        $this->assertNull($log->old_values['fields']['sitio_id']);
        $this->assertSame('Sitio Ilaya', $log->new_values['fields']['sitio_id']);
    }

    // Address text and certificate fields

    public function test_document_fields_use_the_sitio_name_or_the_legacy_text(): void
    {
        $ilaya = $this->sitio('Sitio Ilaya');
        $withSitio = $this->resident($ilaya);
        $values = app(ReservationDocumentInformation::class)->profile($withSitio);
        $this->assertSame('Sitio Ilaya', $values['resident_sitio']);
        $this->assertSame('Sitio Ilaya', $values['resident_address_zone_purok']);
        $this->assertStringContainsString('Sitio Ilaya', $values['resident_address']);

        $legacy = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $profile = $legacy->profile()->make();
        $profile->forceFill(['address_street' => 'Old Street', 'address_zone_purok' => 'Purok Dos'])->save();
        $this->assertSame('Old Street, Purok Dos, Barangay Calayo, Nasugbu, Batangas', ResidentIdentity::address($profile));
        $values = app(ReservationDocumentInformation::class)->profile($legacy);
        $this->assertSame('Purok Dos', $values['resident_sitio']);
        $this->assertSame('Purok Dos', $values['resident_address_zone_purok']);
        $this->assertArrayHasKey('resident_sitio', DocumentField::SYSTEM_FIELDS);
    }

    // Legacy residents

    public function test_legacy_note_shows_only_without_a_sitio_and_booking_is_not_blocked(): void
    {
        $legacy = $this->resident(null);
        $this->signIn($legacy)->get(route('resident.home'))->assertOk()->assertDontSee('data-sitio-missing-note', false);

        $this->sitio('Sitio Ilaya');
        $this->get(route('resident.home'))->assertOk()->assertSee('Choose your sitio in your profile so your address is complete.');
        $this->get(route('resident.profile.edit'))->assertOk()->assertSee('Choose your sitio in your profile so your address is complete.');
        $service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
        $this->post(route('resident.reservations.service'), ['service_id' => $service->id])->assertRedirect(route('resident.reservations.requirements'));

        $withSitio = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $profile = $withSitio->profile()->make();
        $profile->forceFill(['sitio_id' => Sitio::sole()->id])->save();
        $this->signIn($withSitio)->get(route('resident.home'))->assertOk()->assertDontSee('data-sitio-missing-note', false);
    }

    // Admin residents list and resident page

    public function test_admin_filters_residents_by_sitio_and_not_set(): void
    {
        $ilaya = $this->sitio('Sitio Ilaya');
        $inSitio = $this->resident($ilaya);
        $inSitio->forceFill(['name' => 'Resident In Ilaya'])->save();
        $legacy = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Resident Legacy', 'privacy_consented_at' => null]);
        $legacy->profile()->make()->forceFill(['address_street' => 'Old Street', 'address_zone_purok' => 'Purok Dos'])->save();

        $this->signIn($this->admin)->get(route('admin.users.index', ['sitio' => $ilaya->id]))->assertOk()
            ->assertSee('Resident In Ilaya')->assertDontSee('Resident Legacy');
        $this->get(route('admin.users.index', ['sitio' => 'none']))->assertOk()->assertSee('Resident Legacy')->assertDontSee('Resident In Ilaya');
        $this->get(route('admin.users.index', ['sitio' => 'drop table']))->assertSessionHasErrors('sitio');

        $this->get(route('admin.users.show', $inSitio))->assertOk()->assertSee('Sitio Ilaya')->assertSee('Privacy consent');
        $this->get(route('admin.users.show', $legacy))->assertOk()->assertSee('Not set (typed: Old Street, Purok Dos)')
            ->assertSee('Not recorded (registered before consent was required)');
    }
}
