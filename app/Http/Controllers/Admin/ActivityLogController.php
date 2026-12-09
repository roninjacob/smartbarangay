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

/** The read-only Activity log: every recorded event in one timeline, and its CSV. Entries are never edited. */
class ActivityLogController extends Controller
{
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

    public function export(FilterActivityLogRequest $request, ActivityFeed $feed, ActivityLogCsv $csv, ActivityRecorder $activity): StreamedResponse
    {
        $filters = $request->filters();
        $adminId = $request->user()->id;

        // Recorded after the last row, so the entry has the exact row count and is not part of its own file.
        return $csv->download($feed->query($filters, $request->period()), 'smartbarangay-activity-log-'.now('Asia/Manila')->format('Y-m-d-His').'.csv',
            fn (int $rows) => $activity->record(ActivityEvents::CSV_EXPORTED, $adminId, null, [], ['report' => 'activity', 'filters' => $filters, 'rows' => $rows]));
    }
}
