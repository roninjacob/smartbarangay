<?php

namespace Tests\Support;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\AdminAttention;
use App\Services\QrTicketIssuer;
use App\Services\ResidentAttention;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** One admin, one approved resident and a service, for the admin and resident interaction tests (08D). */
abstract class InteractionTestCase extends TestCase
{
    protected User $resident;

    protected User $admin;

    protected Service $service;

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
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2026-10-28 10:00:00', 'Asia/Manila'));
        $this->resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Ana Reyes', 'contact_number' => '09171234567', 'address' => 'Old Street']);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Office Admin']);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    protected function request(string $status, string $date = '2026-10-30', ?User $resident = null): Reservation
    {
        $slot = Schedule::create(['date' => $date, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5, 'is_active' => true]);
        $resident ??= $this->resident;
        $reservation = $resident->reservations()->make(['service_id' => $this->service->id, 'schedule_id' => $slot->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => '0.00', 'appointment_date' => $date, 'appointment_start_time' => '09:00:00', 'appointment_end_time' => '10:00:00',
            'resident_snapshot' => ['resident_name' => $resident->name, 'resident_contact' => null]])->save();
        if (in_array($status, ['approved', 'ready_for_pickup'], true)) {
            app(QrTicketIssuer::class)->issue($reservation);
        }
        if ($status === 'ready_for_pickup') {
            $reservation->statusHistories()->create(['from_status' => 'approved', 'to_status' => $status, 'changed_by' => $this->admin->id, 'changed_at' => now('UTC')]);
        }

        return $reservation->refresh();
    }

    protected function decide(string $status, ?string $message = 'Please correct your birthdate.', array $fields = []): TestResponse
    {
        return $this->actingAs($this->admin)->patch(route('admin.users.residency', $this->resident), ['residency_status' => $status,
            'expected_residency_revision' => $this->resident->refresh()->residency_revision, 'resident_message' => $message, 'fields_to_fix' => $fields]);
    }

    protected function adminItem(string $key): int
    {
        return (int) (collect(app(AdminAttention::class)->items(fresh: true))->firstWhere('key', $key)?->count ?? 0);
    }

    /** @return list<string> */
    protected function residentItems(): array
    {
        return array_map(fn ($item) => $item->key, app(ResidentAttention::class)->items($this->resident->refresh()));
    }

    /** @return list<string> */
    protected function titles(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }
}
