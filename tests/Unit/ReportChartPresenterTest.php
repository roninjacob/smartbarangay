<?php

namespace Tests\Unit;

use App\View\Presenters\ReportChartPresenter;
use Tests\TestCase;

/** Prompt 06B-2: the report charts are drawn from the report services' data, with a title that states the takeaway. */
class ReportChartPresenterTest extends TestCase
{
    private ReportChartPresenter $charts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->charts = new ReportChartPresenter;
    }

    public function test_columns_scale_to_the_busiest_bucket_and_name_it(): void
    {
        $chart = $this->charts->columns([
            ['label' => '2026-06', 'count' => 31], ['label' => '2026-07', 'count' => 38], ['label' => '2026-11', 'count' => 51],
        ], 'month', 'request', 'requests');

        $this->assertSame('November 2026 was the busiest month: 51 requests', $chart['title']);
        $this->assertSame(['0', '20', '40', '60', '80'], array_column($chart['ticks'], 'label'));
        $this->assertSame([false, false, true], array_column($chart['columns'], 'peak'));
        $this->assertSame(['Jun', 'Jul', 'Nov'], array_column($chart['columns'], 'label'));
        $this->assertSame('November 2026: 51 requests', $chart['columns'][2]['title']);
        // Taller values draw taller columns from the same baseline.
        $this->assertSame(226.0, $chart['columns'][2]['y'] + $chart['columns'][2]['height']);
        $this->assertGreaterThan($chart['columns'][0]['height'], $chart['columns'][2]['height']);
    }

    public function test_columns_report_ties_and_draw_nothing_for_an_empty_period(): void
    {
        $tied = $this->charts->columns([['label' => '2026-12-07', 'count' => 2], ['label' => '2026-12-08', 'count' => 2]], 'day', 'check-in', 'check-ins');
        $this->assertSame('The busiest days had 2 check-ins each (2 tied)', $tied['title']);
        $this->assertNull($this->charts->columns([['label' => '2026-12-07', 'count' => 0]], 'day', 'request', 'requests'));
        $this->assertNull($this->charts->columns([], 'day', 'request', 'requests'));
    }

    public function test_service_bars_rank_by_value_and_keep_full_names_in_titles(): void
    {
        $chart = $this->charts->bars([
            ['name' => 'Barangay Clearance', 'value' => 22, 'display' => '22 requests'],
            ['name' => 'Certificate of Residency for a very long purpose', 'value' => 11, 'display' => '11 requests'],
        ], 'is the most requested service');

        $this->assertSame('Barangay Clearance is the most requested service', $chart['title']);
        $this->assertSame([300.0, 150.0], array_column($chart['bars'], 'width'));
        $this->assertSame('Certificate of Residency for a very long purpose: 11 requests', $chart['bars'][1]['title']);
        $this->assertLessThanOrEqual(24, mb_strlen($chart['bars'][1]['name']));
        $this->assertNull($this->charts->bars([], 'is the most requested service'));
    }

    public function test_status_donut_gives_every_status_a_share_and_a_label(): void
    {
        $chart = $this->charts->donut(['completed' => 34, 'ready_for_pickup' => 4, 'approved' => 5, 'under_review' => 3,
            'pending' => 2, 'rejected' => 1, 'cancelled' => 2], 51);

        $this->assertSame('67% of these requests are Completed', $chart['title']);
        $this->assertSame(['Completed', 'Ready for Pickup', 'Approved', 'Under Review', 'Pending', 'Rejected', 'Cancelled'], array_column($chart['segments'], 'label'));
        $this->assertSame('0.00', $chart['segments'][0]['offset']);
        $this->assertSame('-66.67', $chart['segments'][1]['offset']);
        $this->assertNull($this->charts->donut([], 0));
    }

    public function test_collections_line_uses_peso_labels_and_marks_the_peak(): void
    {
        $chart = $this->charts->line([['label' => '2026-10', 'amount' => '1190.00'], ['label' => '2026-11', 'amount' => '1320.00']], 'month', '2510.00', 50);

        $this->assertSame('₱2,510.00 collected from 50 payments; highest on November 2026', $chart['title']);
        $this->assertSame('₱1,320.00', $chart['peak']['display']);
        $this->assertStringStartsWith('M58 ', $chart['path']);
        $this->assertStringEndsWith(' Z', $chart['area']);
        $this->assertSame('₱0', $chart['ticks'][0]['label']);
        $this->assertNull($this->charts->line([['label' => '2026-11', 'amount' => '0.00']], 'month', '0.00', 0));
    }
}
