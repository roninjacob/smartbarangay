<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\ActivityFeed;
use App\Services\ActivityRecorder;
use App\Support\Mask;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 06G: the Activity log (recording, migration, one timeline from every source, filters, access, CSV). */
class ActivityLogTest extends TestCase
{
    private User $admin;

    private User $resident;

    private Service $service;

    private Schedule $schedule;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        // Tuesday, December 8, 2026, 9:00 AM in Manila.
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:00:00', 'UTC'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Admin Rosa', 'email' => 'rosa@example.test']);
        $this->resident = User::factory()->create(['is_active' => true, 'name' => 'Juan Dela Cruz', 'email' => 'juan@example.test', 'contact_number' => '09171234567']);
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '50.00']);
        $this->schedule = Schedule::create(['date' => '2026-12-20', 'start_time' => '08:00:00', 'end_time' => '12:00:00', 'capacity' => 100]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function reservation(string $createdAt = '2026-12-07 01:00:00', ?User $resident = null): Reservation
    {
        $reservation = Reservation::create(['user_id' => ($resident ?? $this->resident)->id, 'service_id' => $this->service->id,
            'schedule_id' => $this->schedule->id, 'status' => 'pending']);
        $reservation->forceFill(['created_at' => $createdAt, 'fee_snapshot' => '50.00'])->save();

        return $reservation;
    }

    private function audit(string $action, string $at, ?int $actor = null, ?int $target = null, array $new = []): void
    {
        $this->travelTo(CarbonImmutable::parse($at, 'UTC'));
        app(ActivityRecorder::class)->record($action, $actor, $target, [], $new);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:00:00', 'UTC'));
    }

    private function auditRows(): array
    {
        return DB::table('audit_logs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    // ---------- Migration ----------

    public function test_migration_adds_columns_backfills_categories_and_rolls_back(): void
    {
        $migration = require database_path('migrations/2026_12_09_000041_extend_audit_logs_for_activity_log.php');
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('audit_logs', 'category'));
        foreach (['updated_service' => 1, 'created_sitio' => 2, 'synced_office_hours_sessions' => 0, 'updated_resident_account' => 3,
            'residency_profile_changed' => 3, 'something_unknown' => 4] as $action => $target) {
            DB::table('audit_logs')->insert(['user_id' => $this->admin->id, 'action' => $action, 'target_id' => $target,
                'old_values' => '{"name":"Old"}', 'new_values' => '{"name":"New"}', 'created_at' => '2026-11-01 00:00:00']);
        }
        $migration->up();

        $this->assertSame(['updated_service' => 'settings', 'created_sitio' => 'settings', 'synced_office_hours_sessions' => 'settings',
            'updated_resident_account' => 'accounts', 'residency_profile_changed' => 'accounts', 'something_unknown' => 'system'],
            DB::table('audit_logs')->orderBy('id')->pluck('category', 'action')->all());
        $this->assertSame(6, DB::table('audit_logs')->where('new_values', '{"name":"New"}')->whereNull('ip_address')->count());
        // Nullable actor and target now work, and rolling back keeps every row the old columns can hold.
        app(ActivityRecorder::class)->record('login_failed', null, null, [], ['identifier' => 'x***@example.test']);
        $migration->down();
        $this->assertSame(6, DB::table('audit_logs')->count());
        $this->assertFalse(DB::getSchemaBuilder()->hasColumns('audit_logs', ['ip_address', 'user_agent']));
        $migration->up();
        $this->assertTrue(DB::getSchemaBuilder()->hasColumns('audit_logs', ['category', 'ip_address', 'user_agent']));
    }

    public function test_audit_records_stay_append_only(): void
    {
        $log = app(ActivityRecorder::class)->record('logout', $this->admin->id, $this->admin->id);
        try {
            $log->forceFill(['action' => 'login_succeeded'])->save();
            $this->fail('Audit records must not be editable.');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        AuditLog::findOrFail($log->id)->delete();
    }

    // ---------- Recording ----------

    public function test_successful_sign_in_and_sign_out_are_recorded_with_ip_and_browser_and_no_secrets(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => self::BROWSER])
            ->post(route('login.store'), ['email' => 'rosa@example.test', 'password' => 'password'])->assertRedirect();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => self::BROWSER])->post(route('logout'))->assertRedirect(route('login'));

        $rows = $this->auditRows();
        $this->assertSame(['login_succeeded', 'logout'], array_column($rows, 'action'));
        foreach ($rows as $row) {
            $this->assertSame(['security', $this->admin->id, $this->admin->id, '203.0.113.9', self::BROWSER],
                [$row['category'], (int) $row['user_id'], (int) $row['target_id'], $row['ip_address'], $row['user_agent']]);
            $this->assertSame(['[]', '[]'], [$row['old_values'], $row['new_values']]);
        }
    }

    public function test_failed_sign_in_masks_the_email_and_links_an_existing_account(): void
    {
        $this->from(route('login'))->post(route('login.store'), ['email' => 'juan@example.test', 'password' => 'Wrong-Secret-9'])->assertSessionHasErrors('email');
        $this->from(route('login'))->post(route('login.store'), ['email' => 'nobody@gmail.com', 'password' => 'Wrong-Secret-9'])->assertSessionHasErrors('email');

        [$known, $unknown] = $this->auditRows();
        $this->assertSame(['login_failed', 'security', null, $this->resident->id], [$known['action'], $known['category'], $known['user_id'], (int) $known['target_id']]);
        $this->assertSame(['identifier' => 'j***@example.test', 'reason' => 'Wrong password'], json_decode($known['new_values'], true));
        $this->assertSame([null, null], [$unknown['user_id'], $unknown['target_id']]);
        $this->assertSame(['identifier' => 'n***@gmail.com', 'reason' => 'No account uses this email'], json_decode($unknown['new_values'], true));
        foreach ([$known, $unknown] as $row) {
            $this->assertStringNotContainsString('Wrong-Secret-9', implode('|', array_map('strval', $row)));
            $this->assertStringNotContainsString('juan@example.test', (string) $row['new_values']);
        }
    }

    public function test_too_many_attempts_record_a_blocked_sign_in(): void
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->from(route('login'))->post(route('login.store'), ['email' => 'juan@example.test', 'password' => 'wrong'.$attempt]);
        }

        $this->assertSame(5, DB::table('audit_logs')->where('action', 'login_failed')->count());
        $blocked = DB::table('audit_logs')->where('action', 'login_throttled')->sole();
        $this->assertSame([null, $this->resident->id, 'security'], [$blocked->user_id, (int) $blocked->target_id, $blocked->category]);
        $this->assertSame(['identifier' => 'j***@example.test'], json_decode($blocked->new_values, true));
        $this->assertSame(['failed' => 5, 'throttled' => 1], AuditLog::signInProblemCounts(null));
    }

    public function test_deactivated_account_sign_in_is_a_failed_sign_in_without_a_sign_out(): void
    {
        $this->resident->forceFill(['is_active' => false])->save();
        $this->from(route('login'))->post(route('login.store'), ['email' => 'juan@example.test', 'password' => 'password'])->assertSessionHasErrors('email');

        $row = DB::table('audit_logs')->sole();
        $this->assertSame(['login_failed', null, $this->resident->id], [$row->action, $row->user_id, (int) $row->target_id]);
        $this->assertSame('Account is deactivated', json_decode($row->new_values, true)['reason']);
    }

    public function test_password_reset_request_and_completion_and_email_verification_are_recorded(): void
    {
        $this->post(route('password.email'), ['email' => 'juan@example.test'])->assertRedirect(route('password.request'));
        $token = Password::createToken($this->resident);
        $this->post(route('password.update'), ['token' => $token, 'email' => 'juan@example.test',
            'password' => 'NewResident123!', 'password_confirmation' => 'NewResident123!'])->assertRedirect(route('login'));
        $unverified = User::factory()->create(['is_active' => true, 'email' => 'maria@example.test', 'email_verified_at' => null]);
        $this->actingAs($unverified)->get(URL::temporarySignedRoute('verification.verify', now()->addHour(),
            ['id' => $unverified->id, 'hash' => sha1('maria@example.test')]))->assertRedirect();

        $rows = collect($this->auditRows())->keyBy('action');
        $this->assertSame([null, $this->resident->id, ['identifier' => 'j***@example.test']],
            [$rows['password_reset_requested']['user_id'], (int) $rows['password_reset_requested']['target_id'], json_decode($rows['password_reset_requested']['new_values'], true)]);
        $this->assertSame([$this->resident->id, $this->resident->id], [(int) $rows['password_reset_completed']['user_id'], (int) $rows['password_reset_completed']['target_id']]);
        $this->assertSame([$unverified->id, 'security'], [(int) $rows['email_verified']['user_id'], $rows['email_verified']['category']]);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString($token, implode('|', array_map('strval', $row)));
            $this->assertStringNotContainsString('NewResident123!', implode('|', array_map('strval', $row)));
        }
    }

    public function test_report_csv_downloads_are_recorded_with_the_report_filters_and_row_count(): void
    {
        $this->reservation();
        $response = $this->actingAs($this->admin)->get(route('admin.reports.reservations.export', ['period' => 'today']));
        $response->assertOk();

        $row = DB::table('audit_logs')->where('action', 'csv_exported')->sole();
        $this->assertSame(['exports', $this->admin->id], [$row->category, (int) $row->user_id]);
        $this->assertSame(['report' => 'reservations', 'filters' => ['period' => 'today'], 'rows' => 0], json_decode($row->new_values, true));
    }

    public function test_masking_helpers(): void
    {
        $this->assertSame(['j***@gmail.com', 'a***', '', '09** *** 4567', '***'],
            [Mask::email('juan@gmail.com'), Mask::email('abc'), Mask::email(null), Mask::phone('0917-123-4567'), Mask::phone('123')]);
    }

    // ---------- One timeline ----------

    public function test_feed_merges_every_source_newest_first(): void
    {
        $reservation = $this->reservation('2026-12-01 01:00:00');
        DB::table('reservation_status_histories')->insert(['reservation_id' => $reservation->id, 'from_status' => 'pending', 'to_status' => 'under_review',
            'changed_by' => $this->admin->id, 'changed_at' => '2026-12-02 01:00:00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('qr_tickets')->insert(['reservation_id' => $reservation->id, 'ticket_code' => 'SB-TICKET-1', 'qr_payload' => '9a6f1f4e-0000-4000-8000-000000000001',
            'generated_at' => '2026-12-03 01:00:00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('checkin_logs')->insert(['reservation_id' => $reservation->id, 'verified_at' => '2026-12-04 01:00:00', 'verification_result' => 'checked_in', 'verified_by' => $this->admin->id]);
        (new ReservationPayment)->forceFill(['reservation_id' => $reservation->id, 'amount' => '50.00', 'paid_at' => '2026-12-05 01:00:00', 'recorded_by' => $this->admin->id])->save();
        DB::table('residency_reviews')->insert(['user_id' => $this->resident->id, 'reviewed_by' => $this->admin->id, 'from_status' => 'pending', 'to_status' => 'approved', 'reviewed_at' => '2026-12-06 01:00:00']);
        $this->audit('updated_service', '2026-12-07 01:00:00', $this->admin->id, $this->service->id, ['name' => 'Barangay Clearance', 'fee_amount' => '60.00']);
        $this->audit('login_failed', '2026-12-07 02:00:00', null, null, ['identifier' => 'x***@example.test', 'reason' => 'No account uses this email']);

        $rows = collect(app(ActivityFeed::class)->paginate([], null)->items());
        $this->assertSame(['login_failed', 'updated_service', 'residency_reviewed', 'payment_recorded', 'checked_in', 'qr_issued', 'status_changed', 'request_submitted'],
            $rows->pluck('event')->all());
        $this->assertSame(['security', 'settings', 'accounts', 'payments', 'pickup', 'pickup', 'requests', 'requests'], $rows->pluck('category')->all());

        $page = $this->actingAs($this->admin)->get(route('admin.activity-log.index'))->assertOk();
        $page->assertSeeInOrder(['Failed sign-in', 'Service changed', 'Residency reviewed', 'Payment recorded', 'Resident checked in', 'QR ticket issued', 'Status changed', 'Request submitted']);
        $page->assertSee('Sign-in failed for x***@example.test: No account uses this email.')->assertSee('Unknown visitor')
            ->assertSee('Pending residency review')->assertSee('Residency approved')->assertSee('₱50.00')
            ->assertSee('Request #'.$reservation->id.' · Barangay Clearance')->assertDontSee('9a6f1f4e-0000-4000-8000-000000000001')
            ->assertSee('1</strong> failed sign-in', false);
    }

    public function test_pagination_across_sources_is_complete_ordered_and_without_duplicates(): void
    {
        $expected = [];
        for ($i = 0; $i < 15; $i++) {
            $reservation = $this->reservation(CarbonImmutable::parse('2026-11-01 00:00:00', 'UTC')->addHours($i * 2)->format('Y-m-d H:i:s'));
            $expected[] = 'request-'.$reservation->id;
            $this->audit('logout', CarbonImmutable::parse('2026-11-01 01:00:00', 'UTC')->addHours($i * 2)->format('Y-m-d H:i:s'), $this->admin->id, $this->admin->id);
            $expected[] = 'audit-'.DB::table('audit_logs')->max('id');
        }
        // Same second, different sources: the fixed priority and source keep the order stable.
        $tie = $this->reservation('2026-11-05 00:00:00');
        $this->audit('logout', '2026-11-05 00:00:00', $this->admin->id, $this->admin->id);
        $expected[] = 'request-'.$tie->id;
        $expected[] = 'audit-'.DB::table('audit_logs')->max('id');

        $first = app(ActivityFeed::class)->paginate([], null);
        $this->assertSame([32, 25, 2], [$first->total(), count($first->items()), $first->lastPage()]);
        $all = collect(app(ActivityFeed::class)->query([], null)->get())->map(fn ($row) => $row->source.'-'.$row->source_id)->all();
        $pages = [];
        foreach ([1, 2] as $number) {
            $pages = [...$pages, ...collect(app(ActivityFeed::class)->query([], null)->forPage($number, 25)->get())->map(fn ($row) => $row->source.'-'.$row->source_id)->all()];
        }
        $this->assertSame($all, $pages);
        $this->assertCount(32, array_unique($pages));
        $this->assertEqualsCanonicalizing($expected, $pages);
        $times = collect(app(ActivityFeed::class)->query([], null)->get())->pluck('occurred_at')->all();
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times);

        $this->actingAs($this->admin)->get(route('admin.activity-log.index', ['page' => 2]))->assertOk()->assertSee('Showing 26–32 of 32 entries');
    }

    public static function filters(): array
    {
        return [
            'category' => [['category' => 'payments'], ['payment_recorded']],
            'actor' => [['actor' => 'admin'], ['payment_recorded', 'updated_service']],
            'resident' => [['resident' => 'resident'], ['payment_recorded', 'request_submitted']],
            'search by name' => [['search' => 'Juan'], ['payment_recorded', 'request_submitted']],
            'search by request number' => [['search' => '#request'], ['payment_recorded', 'request_submitted']],
            'search by ip' => [['search' => '198.51.100.7'], ['login_failed']],
            'search by event words' => [['search' => 'failed sign'], ['login_failed']],
            'search with a LIKE wildcard' => [['search' => '%'], []],
            'today' => [['period' => 'today'], ['login_failed']],
            'last 7 days' => [['period' => 'last_7'], ['login_failed', 'payment_recorded', 'request_submitted']],
            'last 30 days' => [['period' => 'last_30'], ['login_failed', 'payment_recorded', 'request_submitted', 'updated_service']],
            'this month' => [['period' => 'month'], ['login_failed', 'payment_recorded', 'request_submitted']],
            'custom' => [['period' => 'custom', 'start' => '2026-11-20', 'end' => '2026-11-20'], ['updated_service']],
        ];
    }

    #[DataProvider('filters')]
    public function test_every_filter_narrows_the_timeline(array $filters, array $events): void
    {
        $reservation = $this->reservation('2026-12-05 01:00:00');
        (new ReservationPayment)->forceFill(['reservation_id' => $reservation->id, 'amount' => '50.00', 'paid_at' => '2026-12-06 01:00:00', 'recorded_by' => $this->admin->id])->save();
        $this->audit('updated_service', '2026-11-20 03:00:00', $this->admin->id, $this->service->id, ['name' => 'Barangay Clearance']);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 00:30:00', 'UTC'));
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->from(route('login'))->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong']);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:00:00', 'UTC'));
        $filters = array_map(fn ($value) => match ($value) {
            'admin' => $this->admin->id, 'resident' => $this->resident->id, '#request' => '#'.$reservation->id, default => $value,
        }, $filters);

        $response = $this->actingAs($this->admin)->get(route('admin.activity-log.index', $filters))->assertOk();
        $this->assertSame($events, collect($response->viewData('activities')->items())->pluck('event')->sort()->values()->all());
        if ($events === []) {
            $response->assertSee('No matching activity');
        }
        if ($filters !== []) {
            $response->assertSee('Clear all');
        }
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->admin);
        foreach ([['category' => 'everything'], ['period' => 'forever'], ['period' => 'custom', 'start' => '2026-12-09', 'end' => '2026-12-01'],
            ['actor' => 999999], ['resident' => 'abc'], ['search' => str_repeat('a', 300)]] as $filters) {
            $response = $this->get(route('admin.activity-log.index', $filters));
            if (isset($filters['search'])) {
                // Long search text is shortened to 100 characters rather than rejected.
                $response->assertOk();

                continue;
            }
            $response->assertRedirect(route('admin.activity-log.index'))->assertSessionHasErrors();
        }
    }

    public function test_detail_panel_shows_old_and_new_values_and_the_device_for_sign_ins(): void
    {
        $this->audit('updated_service', '2026-12-07 01:00:00', $this->admin->id, $this->service->id);
        DB::table('audit_logs')->where('action', 'updated_service')->update(['old_values' => json_encode(['name' => 'Barangay Clearance', 'fee_amount' => '50.00', 'is_active' => true]),
            'new_values' => json_encode(['name' => 'Barangay Clearance', 'fee_amount' => '75.00', 'is_active' => false])]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36'])
            ->from(route('login'))->post(route('login.store'), ['email' => 'juan@example.test', 'password' => 'wrong']);

        $this->actingAs($this->admin)->get(route('admin.activity-log.index'))->assertOk()
            ->assertSee('Service: Barangay Clearance')->assertSee(route('admin.services.edit', $this->service), false)
            ->assertSeeInOrder(['Fee', '50.00', '75.00', 'Active', 'Yes', 'No'])
            ->assertSee('203.0.113.9')->assertSee('Chrome on Android')
            ->assertSee('All activity for Juan Dela Cruz')->assertDontSee('juan@example.test');
    }

    // ---------- Access ----------

    public function test_only_admins_can_open_or_export_and_nothing_can_be_changed(): void
    {
        foreach (['admin.activity-log.index', 'admin.activity-log.export'] as $name) {
            $this->get(route($name))->assertRedirect(route('login'));
        }
        foreach (['admin.activity-log.index', 'admin.activity-log.export'] as $name) {
            $this->actingAs($this->resident)->get(route($name))->assertForbidden();
        }
        $this->actingAs($this->admin)->get(route('admin.activity-log.index'))->assertOk()->assertDontSee('Delete entry')->assertDontSee('Edit entry');
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}(route('admin.activity-log.index'))->assertStatus(405);
        }
        $this->get(route('admin.home'))->assertSee(route('admin.activity-log.index'), false);
    }

    public function test_a_page_of_25_entries_uses_a_fixed_number_of_queries(): void
    {
        $this->actingAs($this->admin);
        $count = function (int $rows) {
            for ($i = 0; $i < $rows; $i++) {
                $resident = User::factory()->create(['is_active' => true]);
                $this->reservation(CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC')->addMinutes($i)->format('Y-m-d H:i:s'), $resident);
                $this->audit('login_succeeded', CarbonImmutable::parse('2026-12-02 00:00:00', 'UTC')->addMinutes($i)->format('Y-m-d H:i:s'), $resident->id, $resident->id);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.activity-log.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $few = $count(2);
        $many = $count(30);
        $this->assertSame($few, $many, 'The Activity log must not run a query per entry.');
        $this->assertLessThanOrEqual(25, $many);
    }

    // ---------- CSV ----------

    public function test_csv_has_a_bom_manila_time_the_page_filters_and_formula_safe_cells_and_is_recorded(): void
    {
        $attacker = User::factory()->create(['is_active' => true, 'name' => '=HYPERLINK("http://evil.test","Click")']);
        $this->reservation('2026-12-07 02:30:00', $attacker);
        $this->reservation('2026-11-01 00:00:00');

        $response = $this->actingAs($this->admin)->get(route('admin.activity-log.export', ['category' => 'requests', 'period' => 'last_7']));
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), array_values(array_filter(explode("\r\n", substr($csv, 3)))));
        $this->assertCount(2, $lines);
        $this->assertSame(['When (Asia/Manila)', 'Category', 'Event', 'By', 'Role', 'Target', 'Summary', 'Details', 'IP address', 'Device', 'Note'], $lines[0]);
        $this->assertSame(['2026-12-07 10:30:00', 'Requests', 'Request submitted', "'=HYPERLINK(\"http://evil.test\",\"Click\")", 'Resident'], array_slice($lines[1], 0, 5));
        $this->assertStringStartsWith("'=HYPERLINK", $lines[1][6]);
        $row = DB::table('audit_logs')->where('action', 'csv_exported')->sole();
        $this->assertSame(['report' => 'activity', 'filters' => ['period' => 'last_7', 'category' => 'requests'], 'rows' => 1], json_decode($row->new_values, true));
        $this->assertSame($this->admin->id, (int) $row->user_id);
    }
}
