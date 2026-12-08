<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\ReservationReports;
use App\View\Presenters\ReportChartPresenter;
use App\View\Presenters\ReportPagePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 06F: the shared Reports layout, period presets, KPIs, takeaway titles, print and the Activity log. */
class ReportsLayoutTest extends TestCase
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
        // Tuesday, December 8, 2026, 9:00 AM in Manila.
        $this->travelTo(CarbonImmutable::parse('2026-12-08 01:00:00', 'UTC'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Admin Rosa']);
        $this->resident = User::factory()->create(['is_active' => true, 'name' => 'Juan Dela Cruz']);
        $this->service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '50.00']);
        $this->schedule = Schedule::create(['date' => '2026-12-20', 'start_time' => '08:00:00', 'end_time' => '12:00:00', 'capacity' => 100]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function reservation(string $status = 'pending', string $createdAt = '2026-12-07 01:00:00'): Reservation
    {
        $reservation = Reservation::create(['user_id' => $this->resident->id, 'service_id' => $this->service->id,
            'schedule_id' => $this->schedule->id, 'status' => $status]);
        $reservation->forceFill(['created_at' => $createdAt, 'fee_snapshot' => '50.00'])->save();

        return $reservation;
    }

    private function payment(string $paidAt = '2026-12-07 02:00:00'): ReservationPayment
    {
        $payment = new ReservationPayment;
        $payment->forceFill(['reservation_id' => $this->reservation('ready_for_pickup', '2026-11-01 00:00:00')->id,
            'amount' => '50.00', 'paid_at' => $paidAt, 'recorded_by' => $this->admin->id])->save();

        return $payment;
    }

    private function checkIn(string $verifiedAt = '2026-12-07 03:00:00'): void
    {
        DB::table('checkin_logs')->insert(['reservation_id' => $this->reservation('ready_for_pickup', '2026-11-01 00:00:00')->id,
            'verified_at' => $verifiedAt, 'verification_result' => 'checked_in', 'verified_by' => $this->admin->id]);
    }

    public static function presets(): array
    {
        return [
            'today' => ['today', 'Dec 8, 2026', 'Dec 8, 2026', '2026-12-07 16:00:00', '2026-12-08 16:00:00'],
            'this week (Monday to Sunday)' => ['week', 'Dec 7, 2026', 'Dec 13, 2026', '2026-12-06 16:00:00', '2026-12-13 16:00:00'],
            'this month' => ['month', 'Dec 1, 2026', 'Dec 31, 2026', '2026-11-30 16:00:00', '2026-12-31 16:00:00'],
            'last month' => ['last_month', 'Nov 1, 2026', 'Nov 30, 2026', '2026-10-31 16:00:00', '2026-11-30 16:00:00'],
            'this year' => ['year', 'Jan 1, 2026', 'Dec 31, 2026', '2025-12-31 16:00:00', '2026-12-31 16:00:00'],
        ];
    }

    #[DataProvider('presets')]
    public function test_presets_resolve_in_manila_time(string $preset, string $start, string $end, string $from, string $until): void
    {
        $period = app(ReservationReports::class)->period(['period' => $preset]);

        $this->assertSame([$start, $end, $from, $until], [$period['start']->format('M j, Y'), $period['end']->format('M j, Y'), $period['from'], $period['until']]);
        $this->assertSame('Asia/Manila', $period['start']->getTimezone()->getName());
    }

    public function test_presets_follow_the_manila_date_not_the_utc_date(): void
    {
        // 4:30 PM UTC on November 30 is already December 1 in Manila.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 16:30:00', 'UTC'));

        $month = app(ReservationReports::class)->period(['period' => 'month']);
        $this->assertSame('December 1–31, 2026', ReportPagePresenter::words($month['start'], $month['end']));
        $this->assertSame('Nov 1, 2026', app(ReservationReports::class)->period(['period' => 'last_month'])['start']->format('M j, Y'));
        $this->assertSame('Dec 1, 2026', app(ReservationReports::class)->period(['period' => 'today'])['start']->format('M j, Y'));
    }

    public function test_ranges_are_written_in_words(): void
    {
        $day = fn (string $date) => CarbonImmutable::parse($date, 'Asia/Manila');

        $this->assertSame('December 8, 2026', ReportPagePresenter::words($day('2026-12-08'), $day('2026-12-08')));
        $this->assertSame('December 1–31, 2026', ReportPagePresenter::words($day('2026-12-01'), $day('2026-12-31')));
        $this->assertSame('November 3 – December 2, 2026', ReportPagePresenter::words($day('2026-11-03'), $day('2026-12-02')));
        $this->assertSame('Dec 30, 2025 – Jan 5, 2026', ReportPagePresenter::words($day('2025-12-30'), $day('2026-01-05')));
    }

    public function test_preset_buttons_custom_range_and_removable_chips(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.reports.reservations', ['period' => 'last_month']))->assertOk()
            ->assertSee('November 1–30, 2026')->assertSee('Period: Last month')->assertSee('Reset to This month')->getContent();

        foreach (['today', 'week', 'month', 'last_month', 'year'] as $preset) {
            $this->assertStringContainsString('data-report-preset="'.$preset.'"', $html);
        }
        $this->assertMatchesRegularExpression('/aria-current="true"\s+data-report-preset="last_month"/', $html);
        $this->assertStringContainsString('name="period" value="custom"', $html);
        $this->assertStringContainsString('href="'.e(route('admin.reports.reservations')).'" aria-label="Remove filter Period: Last month"', $html);

        $this->actingAs($this->admin)->get(route('admin.reports.reservations', ['period' => 'custom', 'start' => '2026-11-03', 'end' => '2026-12-02']))
            ->assertOk()->assertSee('November 3 – December 2, 2026')->assertSee('Period: November 3 – December 2, 2026');
        $this->actingAs($this->admin)->get(route('admin.reports.reservations', ['period' => 'custom', 'start' => '2026-12-02', 'end' => '2026-11-03']))
            ->assertRedirect(route('admin.reports.reservations'))->assertSessionHasErrors('end');
    }

    public function test_kpis_come_from_the_report_figures(): void
    {
        $period = app(ReservationReports::class)->period([]);
        $reservations = new ReportPagePresenter('reservations', [], $period, ['total' => 10, 'counts' => ['pending' => 2, 'under_review' => 1,
            'approved' => 1, 'ready_for_pickup' => 1, 'completed' => 3, 'cancelled' => 1, 'rejected' => 1]]);
        $this->assertSame([['Total requests', 10], ['Completed', 3], ['Still in progress', 5], ['Cancelled or rejected', 2]],
            array_map(fn ($kpi) => [$kpi['label'], $kpi['value']], $reservations->kpis()));
        $this->assertSame('30% of these requests', $reservations->kpis()[1]['note']);

        $collections = (new ReportPagePresenter('collections', [], $period, ['amount' => '1234.50', 'count' => 3, 'integrity_count' => 1]))->kpis();
        $this->assertSame(['₱1,234.50', 3, '₱411.50', 1], [$collections[0]['formatted'], $collections[1]['value'], $collections[2]['formatted'], $collections[3]['value']]);
        $this->assertSame('danger', $collections[3]['tone']);

        $events = (new ReportPagePresenter('checkins', [], $period, ['count' => 5, 'issues' => 0, 'bucket' => 'day',
            'series' => [['label' => '2026-12-07', 'count' => 4], ['label' => '2026-12-08', 'count' => 1]],
            'ranking' => [['name' => 'Barangay Clearance', 'count' => 4]]], new ReportChartPresenter))->kpis();
        $this->assertSame([5, 'Dec 7', 'Barangay Clearance', 0], array_column($events, 'value'));
        $this->assertSame(['4 check-ins', '4 check-ins'], [$events[1]['note'], $events[2]['note']]);
    }

    public function test_pages_show_kpis_and_takeaway_titles_from_synthetic_data(): void
    {
        $this->reservation('completed');
        $this->reservation('pending');
        $this->reservation('cancelled', '2026-12-08 00:30:00');
        $this->actingAs($this->admin)->get(route('admin.reports.reservations'))->assertOk()
            ->assertSee('Total requests')->assertSee('Cancelled or rejected')->assertSee('Dec 7 was the busiest day: 2 requests')
            ->assertSee('Barangay Clearance is the most requested service')->assertSee('Open Collections')
            ->assertSee('Day (Philippine time)')->assertSee('View exact chart dates and counts');

        $this->payment();
        $this->payment('2026-12-08 00:00:00');
        $this->actingAs($this->admin)->get(route('admin.reports.collections'))->assertOk()
            ->assertSee('Amount collected')->assertSee('₱100.00 collected from 2 payments')
            ->assertSee('Barangay Clearance brought in the most')->assertSee('Average payment')->assertDontSee('₱₱');

        $this->checkIn();
        $this->actingAs($this->admin)->get(route('admin.reports.checkins'))->assertOk()
            ->assertSee('Check-ins recorded')->assertSee('Busiest day')->assertSee('Barangay Clearance had the most check-ins');
    }

    public static function kinds(): array
    {
        return [['reservations', 'No submissions in this period.'], ['collections', 'No valid recorded collections in this period.'],
            ['checkins', 'No valid recorded events in this period.'], ['documents', 'No valid recorded events in this period.']];
    }

    #[DataProvider('kinds')]
    public function test_every_report_has_empty_states_and_print_markers(string $kind, string $empty): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.reports.'.$kind))->assertOk()->assertSee($empty)
            ->assertSee('Barangay Calayo, Nasugbu, Batangas · SmartBarangay')->assertSee('Printed Dec 8, 2026, 9:00 AM')
            ->assertSee('December 1–31, 2026')->assertSee(route('admin.reports.'.$kind.'.export'), false)->getContent();

        $this->assertStringNotContainsString('class="chart"', $html);
        $this->assertStringContainsString('data-report-print-head', $html);
        $this->assertStringContainsString('data-report-print>', $html);
        $this->assertStringContainsString('class="rp-hero"', $html);
    }

    #[DataProvider('kinds')]
    public function test_filter_errors_hide_print_and_download(string $kind): void
    {
        $this->actingAs($this->admin)->get(route('admin.reports.'.$kind, ['period' => 'custom']))->assertRedirect();
        $html = $this->actingAs($this->admin)->get(route('admin.reports.'.$kind))->assertOk()->assertSee('Please correct the filters.')->getContent();

        $this->assertStringNotContainsString('data-report-print>', $html);
        $this->assertStringNotContainsString(route('admin.reports.'.$kind.'.export'), $html);
    }

    #[DataProvider('kinds')]
    public function test_query_budget_does_not_grow_with_data(string $kind): void
    {
        $count = function () use ($kind) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.reports.'.$kind))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $this->reservation();
        $this->payment();
        $this->checkIn();
        $small = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->reservation('completed', '2026-12-0'.($i + 1).' 01:00:00');
            $this->payment('2026-12-0'.($i + 1).' 02:00:00');
            $this->checkIn('2026-12-0'.($i + 1).' 03:00:00');
        }

        $this->assertSame($small, $count());
        $this->assertLessThanOrEqual(['reservations' => 14, 'collections' => 18, 'checkins' => 15, 'documents' => 15][$kind], $small);
    }

    public function test_activity_log_is_admin_only(): void
    {
        $this->get(route('admin.reservation-logs.index'))->assertRedirect(route('login'));
        $this->actingAs($this->resident)->get(route('admin.reservation-logs.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.reservation-logs.index'))->assertOk()->assertSee('All time');
    }

    public function test_activity_log_filters_by_date_status_and_admin(): void
    {
        $other = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Admin Ben']);
        $old = $this->reservation('approved', '2026-11-10 01:00:00');
        $old->statusHistories()->create(['from_status' => 'pending', 'to_status' => 'approved', 'changed_at' => '2026-11-11 01:00:00', 'changed_by' => $other->id]);
        $new = $this->reservation('under_review', '2026-12-07 01:00:00');
        $new->statusHistories()->create(['from_status' => 'pending', 'to_status' => 'under_review', 'changed_at' => '2026-12-07 02:00:00', 'changed_by' => $this->admin->id, 'notes' => 'Checking ID']);
        $types = fn ($response) => collect($response->viewData('activities')->items())->map(fn ($a) => $a['type'].'#'.$a['reservation_id'])->all();

        $all = $this->actingAs($this->admin)->get(route('admin.reservation-logs.index'))->assertOk();
        $this->assertCount(4, $all->viewData('activities')->items());

        $month = $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', ['period' => 'month']))->assertOk()
            ->assertSee('December 1–31, 2026')->assertSee('Date: This month');
        $this->assertSame(['status_changed#'.$new->id, 'submitted#'.$new->id], $types($month));

        $lastMonth = $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', ['period' => 'last_month', 'status' => 'approved']))->assertOk()
            ->assertSee('Changed to: Approved');
        $this->assertSame(['status_changed#'.$old->id], $types($lastMonth));

        $byAdmin = $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', ['actor' => $this->admin->id]))->assertOk()
            ->assertSee('By: Admin Rosa')->assertSee('Checking ID')->assertSee(route('admin.reservations.show', $new), false)->assertSee('Under Review');
        $this->assertSame(['status_changed#'.$new->id], $types($byAdmin));
        $this->assertStringContainsString('actor='.$this->admin->id, $byAdmin->viewData('activities')->url(2));

        $custom = $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', ['period' => 'custom', 'start' => '2026-11-11', 'end' => '2026-11-11']));
        $this->assertSame(['status_changed#'.$old->id], $types($custom->assertOk()->assertSee('November 11, 2026')));

        $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', ['period' => 'year', 'status' => 'completed']))->assertOk()->assertSee('No matching activities');
    }

    public function test_activity_log_rejects_bad_filters(): void
    {
        foreach ([['actor' => $this->resident->id], ['actor' => 'abc'], ['status' => 'archived'], ['period' => 'forever'],
            ['period' => 'custom', 'start' => '2026-12-08', 'end' => '2026-12-01']] as $filters) {
            $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', $filters))
                ->assertRedirect(route('admin.reservation-logs.index'))->assertSessionHasErrors();
        }
    }

    public function test_activity_log_query_budget_is_fixed(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.reservation-logs.index', ['period' => 'month', 'actor' => $this->admin->id]))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $this->payment();
        $small = $count();
        for ($i = 0; $i < 8; $i++) {
            $this->payment();
        }

        $this->assertSame($small, $count());
    }
}
