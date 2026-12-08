<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterReservationLogsRequest;
use App\Models\User;
use App\Services\ReservationActivityTimeline;
use App\Services\ReservationReports;
use App\View\Presenters\ReservationLogPagePresenter;
use Illuminate\View\View;

class ReservationLogController extends Controller
{
    public function index(FilterReservationLogsRequest $request, ReservationActivityTimeline $timeline, ReservationReports $reports): View
    {
        $filters = $request->validated();
        $period = filled($filters['period'] ?? null) ? $reports->period($filters) : null;
        $page = new ReservationLogPagePresenter($filters, $period, User::query()->admins()->get(['id', 'name']));

        return view('admin.reservation-logs.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Activity log', 'pageHeading' => 'Activity log', 'pageSection' => 'Insights',
            'activities' => $timeline->paginate($filters, $period), 'filters' => $filters, 'page' => $page,
        ]);
    }
}
