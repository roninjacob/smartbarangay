<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CheckInReportRequest;
use App\Http\Requests\Admin\DocumentReportRequest;
use App\Http\Requests\Admin\ReservationReportRequest;
use App\Services\RecordedEventReports;
use App\Services\ReportQueries;
use App\Services\ReservationReports;
use App\View\Presenters\ReportChartPresenter;
use App\View\Presenters\ReportPagePresenter;
use Illuminate\View\View;
use RuntimeException;

/** Reports ng naka-record na check-ins at finalized PDFs. */
class RecordedEventReportController extends Controller
{
    /** Check-ins report. */
    public function checkins(CheckInReportRequest $request): View
    {
        return $this->render($request, 'checkins', 'Recorded Check-ins');
    }

    /** Finalized documents report. */
    public function documents(DocumentReportRequest $request): View
    {
        return $this->render($request, 'documents', 'Finalized PDFs');
    }

    private function render(ReservationReportRequest $request, string $kind, string $title): View
    {
        $filters = ['period' => 'month', ...$request->safe()->except('page')];
        $period = app(ReservationReports::class)->period($filters);
        $report = null;
        $reportError = null;
        try {
            if (! $request->session()->has('errors')) {
                $report = app(RecordedEventReports::class)->data($kind, $filters, $period);
            }
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== ReportQueries::RECONCILIATION_FAILED) {
                throw $exception;
            }
            $reportError = ReportQueries::RECONCILIATION_FAILED;
        }

        $page = new ReportPagePresenter($kind, $filters, $period, $report, new ReportChartPresenter);

        return view('admin.reports.'.$kind, ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => $title, 'pageHeading' => $title,
            'pageSection' => 'Reports & Analytics', 'filters' => $filters, 'period' => $period,
            'report' => $report, 'reportError' => $reportError, 'kind' => $kind, 'title' => $title,
            'page' => $page, ...$page->charts()]);
    }
}
