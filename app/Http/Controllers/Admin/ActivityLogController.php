<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterActivityLogRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ActivityFeed;
use App\Services\ActivityLogCsv;
use App\Services\ActivityRecorder;
use App\Support\ActivityEvents;
use App\View\Presenters\ActivityEntryPresenter;
use App\View\Presenters\ActivityLogPagePresenter;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Activity log ni admin (read-only): lahat ng naka-record na event sa isang timeline, pati CSV. Hindi ine-edit ang
 * entries.
 */
class ActivityLogController extends Controller
{
    /** Ipinapakita ang timeline ayon sa filters. */
    public function index(FilterActivityLogRequest $request, ActivityFeed $feed): View
    {
        $filters = $request->filters();
        $period = $request->period();
        $residentName = isset($filters['resident']) ? User::whereKey($filters['resident'])->value('name') : null;
        $page = new ActivityLogPagePresenter($filters, $period, User::query()->admins()->get(['id', 'name']),
            AuditLog::signInProblemCounts($period), $residentName);

        return view('admin.activity-log.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Activity log', 'pageHeading' => 'Activity log', 'pageSection' => 'Insights',
            'activities' => $feed->paginate($filters, $period)->through(ActivityEntryPresenter::make(...)),
            'page' => $page, 'problems' => $page->signInProblems(),
        ]);
    }

    /** Dina-download ang CSV ng Activity log at nire-record ang export. */
    public function export(FilterActivityLogRequest $request, ActivityFeed $feed, ActivityLogCsv $csv, ActivityRecorder $activity): StreamedResponse
    {
        $filters = $request->filters();
        $adminId = $request->user()->id;

        // Nire-record pagkatapos ng huling row para eksakto ang bilang at hindi kasama ang sarili nito sa file.
        return $csv->download($feed->query($filters, $request->period()), 'smartbarangay-activity-log-'.now('Asia/Manila')->format('Y-m-d-His').'.csv',
            fn (int $rows) => $activity->record(ActivityEvents::CSV_EXPORTED, $adminId, null, [], ['report' => 'activity', 'filters' => $filters, 'rows' => $rows]));
    }
}
