<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CheckInReportRequest;
use App\Http\Requests\Admin\CollectionReportRequest;
use App\Http\Requests\Admin\DocumentReportRequest;
use App\Http\Requests\Admin\ReservationReportRequest;
use App\Services\ActivityRecorder;
use App\Services\ReportCsvExports;
use App\Services\ReportExportException;
use App\Services\ReportQueries;
use App\Services\ReservationReports;
use App\Support\ActivityEvents;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** CSV download ng bawat report. */
class ReportExportController extends Controller
{
    /** CSV ng reservation report. */
    public function reservations(ReservationReportRequest $request): Response
    {
        return $this->download($request, 'reservations');
    }

    /** CSV ng collections report. */
    public function collections(CollectionReportRequest $request): Response
    {
        return $this->download($request, 'collections');
    }

    /** CSV ng check-ins report. */
    public function checkins(CheckInReportRequest $request): Response
    {
        return $this->download($request, 'checkins');
    }

    /** CSV ng documents report. */
    public function documents(DocumentReportRequest $request): Response
    {
        return $this->download($request, 'documents');
    }

    private function download(ReservationReportRequest $request, string $kind): Response
    {
        // Metadata lang ang HEAD at hindi gumagawa ng CSV.
        if ($request->isMethod('HEAD')) {
            return response('', 200, ['Cache-Control' => 'private, no-store']);
        }
        $filters = ['period' => 'month', ...$request->safe()->except('page')];
        try {
            $response = app(ReportCsvExports::class)->download($kind, $filters, app(ReservationReports::class)->period($filters));
            app(ActivityRecorder::class)->record(ActivityEvents::CSV_EXPORTED, $request->user()->id, null, [],
                ['report' => $kind, 'filters' => $filters, 'rows' => (int) $response->headers->get('X-Report-Rows')]);

            return $response;
        } catch (Throwable $exception) {
            $known = $exception instanceof ReportExportException || $exception->getMessage() === ReportQueries::RECONCILIATION_FAILED;
            if (! $known) {
                report($exception);
            }
            $message = $known ? $exception->getMessage() : 'CSV preparation failed. No download was created. Contact the system administrator.';

            return redirect()->route('admin.reports.'.$kind, $filters)->withErrors(['export' => $message]);
        }
    }
}
