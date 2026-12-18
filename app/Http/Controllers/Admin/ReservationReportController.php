<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReservationReportRequest;
use App\Services\ReportQueries;
use App\Services\ReservationReports;
use App\View\Presenters\ReportChartPresenter;
use App\View\Presenters\ReportPagePresenter;
use Illuminate\View\View;
use RuntimeException;

/** Reservation report: bilang ng requests ayon sa status, service at period. */
class ReservationReportController extends Controller
{
    /** Kinukuha ang data ng report at ipinapakita ang page. */
    public function __invoke(ReservationReportRequest $request, ReservationReports $reports): View
    {
        $filters = ['period' => 'month', ...$request->safe()->except('page')];
        $period = $reports->period($filters);
        $error = null;
        $data = null;
        try {
            if (! $request->session()->has('errors')) {
                $data = $reports->data($filters, $period);
            }
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== ReportQueries::RECONCILIATION_FAILED) {
                throw $exception;
            }
            $error = ReportQueries::RECONCILIATION_FAILED;
        }

        $page = new ReportPagePresenter('reservations', $filters, $period, $data, new ReportChartPresenter);

        return view('admin.reports.reservations', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Reservation Report', 'pageHeading' => 'Reservation Report', 'pageSection' => 'Reports & Analytics',
            'filters' => $filters, 'period' => $period, 'report' => $data, 'reportError' => $error,
            'page' => $page, ...$page->charts(),
        ]);
    }
}
