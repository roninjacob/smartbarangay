<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Logic that moved from controllers into model scopes and accessors (prompt 03d). */
class ModelScopesTest extends TestCase
{
    private User $resident;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-11-20 14:00:00', 'Asia/Manila'));
        $this->resident = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => 'Maria Synthetic']);
        $this->service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    private function reservation(string $status, string $date = '2026-11-19', string $start = '09:00:00', string $end = '10:00:00', bool $snapshot = true, ?Service $service = null): Reservation
    {
        $schedule = Schedule::create(['date' => $date, 'start_time' => sprintf('%02d:00:00', 6 + Schedule::count()), 'end_time' => '23:00:00', 'capacity' => 5]);
        $reservation = $this->resident->reservations()->make(['service_id' => ($service ?? $this->service)->id, 'schedule_id' => $schedule->id, 'status' => $status]);
        if ($snapshot) {
            $reservation->forceFill(['appointment_date' => $date, 'appointment_start_time' => $start, 'appointment_end_time' => $end]);
        }
        $reservation->save();

        return $reservation;
    }

    public function test_appointment_accessors_use_the_snapshot_in_philippine_time(): void
    {
        $reservation = $this->reservation('approved', '2026-11-21', '09:00:00', '10:30:00');
        $this->assertSame('2026-11-21 09:00', $reservation->appointment_starts_at->format('Y-m-d H:i'));
        $this->assertSame('Asia/Manila', $reservation->appointment_ends_at->timezoneName);
        $this->assertSame('9:00 AM – 10:30 AM', $reservation->appointment_time_range);
        $legacy = $this->reservation('approved', '2026-11-21', snapshot: false);
        $this->assertNull($legacy->appointment_starts_at);
        $this->assertNull($legacy->appointment_ends_at);
        $this->assertStringContainsString('AM – ', $legacy->appointment_time_range, 'legacy requests fall back to the schedule');
    }

    public function test_past_not_reviewed_uses_the_exact_end_time_today(): void
    {
        $ended = $this->reservation('pending', '2026-11-20', '12:00:00', '13:59:59');
        $endsNow = $this->reservation('under_review', '2026-11-20', '13:00:00', '14:00:00');
        $yesterday = $this->reservation('under_review');
        $this->reservation('approved');
        $this->reservation('pending', '2026-11-19', snapshot: false);
        $ids = Reservation::pastNotReviewed(now('Asia/Manila'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ended->id, $yesterday->id], $ids);
        $this->assertNotContains($endsNow->id, $ids);
    }

    public function test_followup_scope_maps_each_filter_and_ignores_unknown_values(): void
    {
        $ready = $this->reservation('ready_for_pickup');
        $arrived = $this->reservation('ready_for_pickup');
        $arrived->checkinLogs()->create(['verification_result' => 'checked_in', 'verified_at' => now(), 'verified_by' => $this->resident->id]);
        $this->assertSame([$ready->id], Reservation::followup('past_appointment')->pluck('id')->all());
        $this->assertSame(2, Reservation::followup(null)->count());
        $this->assertSame(2, Reservation::followup('unknown')->count());
    }

    public function test_resident_list_scopes(): void
    {
        $pending = $this->reservation('pending');
        $completed = $this->reservation('completed', service: Service::create(['name' => 'Indigency', 'fee_amount' => '0.00']));
        $this->assertSame([$pending->id], Reservation::inResidentView('active')->pluck('id')->all());
        $this->assertSame([$completed->id], Reservation::inResidentView('history')->pluck('id')->all());
        $this->assertSame(2, Reservation::inResidentView('all')->count());
        $this->assertSame([$completed->id], Reservation::searchServiceOrNumber('Indig')->pluck('id')->all());
        $this->assertSame([$pending->id], Reservation::searchServiceOrNumber('#'.$pending->id)->pluck('id')->all());
        $this->assertSame(2, Reservation::searchServiceOrNumber('')->count());
        $this->assertSame([$pending->id], Reservation::withStatus('pending')->pluck('id')->all());
    }

    public function test_on_appointment_date_includes_legacy_requests_by_schedule_date(): void
    {
        $snapshot = $this->reservation('pending', '2026-11-20');
        $legacy = $this->reservation('pending', '2026-11-20', snapshot: false);
        $this->reservation('pending', '2026-11-21');
        $this->assertEqualsCanonicalizing([$snapshot->id, $legacy->id], Reservation::onAppointmentDate('2026-11-20')->pluck('id')->all());
    }

    public function test_counts_by_status_include_every_status(): void
    {
        $this->reservation('pending');
        $this->reservation('pending');
        $counts = Reservation::countsByStatus(Reservation::query());
        $this->assertSame(count(ReservationStatus::cases()), count($counts));
        $this->assertSame(2, $counts['pending']);
        $this->assertSame(0, $counts['completed']);
    }

    public function test_latest_history_to_picks_the_newest_matching_row(): void
    {
        $reservation = $this->reservation('rejected');
        $reservation->statusHistories()->create(['from_status' => 'pending', 'to_status' => 'rejected', 'changed_by' => $this->resident->id, 'changed_at' => '2026-11-18 01:00:00', 'resident_message' => 'Old']);
        $reservation->statusHistories()->create(['from_status' => 'pending', 'to_status' => 'rejected', 'changed_by' => $this->resident->id, 'changed_at' => '2026-11-19 01:00:00', 'resident_message' => 'New']);
        $this->assertSame('New', $reservation->latestHistoryTo(ReservationStatus::Rejected)->resident_message);
        $this->assertNull($reservation->latestHistoryTo(ReservationStatus::Cancelled));
    }

    public function test_user_filter_scopes(): void
    {
        $sitio = new Sitio;
        $sitio->forceFill(['name' => 'Sitio Ilaya', 'is_active' => true])->save();
        $this->resident->profile()->make()->forceFill(['sitio_id' => $sitio->id])->save();
        $legacy = User::factory()->unverified()->create(['role' => UserRole::Resident, 'is_active' => false, 'email' => 'legacy@example.test']);
        User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $this->assertSame(2, User::residents()->count());
        $this->assertSame([$this->resident->id], User::residents()->inSitio((string) $sitio->id)->pluck('id')->all());
        $this->assertSame([$legacy->id], User::residents()->inSitio('none')->pluck('id')->all());
        $this->assertSame([$legacy->id], User::residents()->search('legacy@')->pluck('id')->all());
        $this->assertSame([$legacy->id], User::residents()->verification('unverified')->accountStatus('inactive')->pluck('id')->all());
        $this->assertSame('Sitio Ilaya', User::residents()->select('users.id')->withSitioName()->whereKey($this->resident->id)->value('sitio_name'));
        $this->assertSame(1, User::notifiableAdmins()->count());
        $this->assertFalse($this->resident->needsSitio());
        $this->assertTrue($legacy->needsSitio());
    }

    public function test_schedule_time_view_splits_today_by_start_time(): void
    {
        $earlier = Schedule::create(['date' => '2026-11-20', 'start_time' => '14:00:00', 'end_time' => '15:00:00', 'capacity' => 5]);
        $later = Schedule::create(['date' => '2026-11-20', 'start_time' => '14:00:01', 'end_time' => '15:00:00', 'capacity' => 5]);
        $asOf = now('Asia/Manila');
        $this->assertSame([$earlier->id], Schedule::timeView('past', $asOf)->pluck('id')->all());
        $this->assertSame([$later->id], Schedule::timeView('upcoming', $asOf)->pluck('id')->all());
        $this->assertSame([$earlier->id], Schedule::betweenDates('2026-11-20', '2026-11-20')->activeStatus(null)->chronological()->limit(1)->pluck('id')->all());
    }
}
