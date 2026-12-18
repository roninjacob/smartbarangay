<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CollectionReportRequest;
use App\Services\CollectionReports;
use App\Services\ReportQueries;
use App\Services\ReservationReports;
use App\View\Presenters\ReportChartPresenter;
use App\View\Presenters\ReportPagePresenter;
use Illuminate\View\View;
use RuntimeException;

/** Collections report: mga bayad na natanggap sa napiling period. */
class CollectionReportController extends Controller
{
    /** Kinukuha ang data ng report at ipinapakita ang page. */
    public function __invoke(CollectionReportRequest $request, CollectionReports $collections, ReservationReports $periods): View
    {
        $filters = ['period' => 'month', 'view' => 'valid', ...$request->safe()->except('page')];
        $period = $periods->period($filters);
        $report = null;
        $reportError = null;
        try {
            if (! $request->session()->has('errors')) {
                $report = $collections->data($filters, $period);
            }
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== ReportQueries::RECONCILIATION_FAILED) {
                throw $exception;
            }
            $reportError = ReportQueries::RECONCILIATION_FAILED;
        }

        $page = new ReportPagePresenter('collections', $filters, $period, $report, new ReportChartPresenter);

        return view('admin.reports.collections', ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'Collections', 'pageHeading' => 'Collections',
            'pageSection' => 'Reports & Analytics', 'filters' => $filters, 'period' => $period,
            'report' => $report, 'reportError' => $reportError, 'page' => $page, ...$page->charts()]);
    }
}
