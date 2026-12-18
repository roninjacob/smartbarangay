<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Services\AdminAttention;
use App\Services\PaymentCollections;
use App\Services\ResidentAttention;
use App\View\Presenters\AdminDashboardPresenter;
use App\View\Presenters\ResidentHomePresenter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Dashboard ni Admin at Home ni Resident. */
class DashboardController extends Controller
{
    /** Home ng resident: pinakabagong request, susunod na appointment at mga paalala. */
    public function resident(Request $request): View
    {
        $reservations = $request->user()->reservations()->getQuery();
        $counts = Reservation::countsByStatus($reservations);
        $recent = (clone $reservations)->with(['service', 'schedule'])->newestFirst()->limit(6)->get();

        return view('dashboards.resident', [
            ...$this->shellData($request),
            'attention' => app(ResidentAttention::class)->items($request->user()),
            // Ang ibang residency status ay item sa attention panel, kasama ang susunod na gagawin.
            'showResidencyBanner' => $request->user()->residency_status === ResidencyStatus::Approved,
            'statuses' => ReservationStatus::cases(),
            'counts' => $counts,
            'totalReservations' => array_sum($counts),
            'inProgress' => $counts[ReservationStatus::Pending->value]
                + $counts[ReservationStatus::UnderReview->value]
                + $counts[ReservationStatus::Approved->value],
            'recentReservations' => $recent,
            'home' => new ResidentHomePresenter($request->user(), now('Asia/Manila'), $recent),
        ]);
    }

    /** Dashboard ni admin: stats, attention items at appointments ngayon. */
    public function admin(Request $request): View
    {
        $now = now('Asia/Manila');
        $counts = Reservation::countsByStatus(Reservation::query());
        $collections = app(PaymentCollections::class)->summary();

        return view('dashboards.admin', [
            ...$this->shellData($request),
            'attention' => app(AdminAttention::class)->items(),
            'counts' => $counts,
            'collections' => $collections,
            'home' => new AdminDashboardPresenter(
                $request->user(), $now, $counts,
                Reservation::submittedBetween($now->copy()->startOfMonth()->utc(), $now->copy()->addDay()->startOfDay()->utc())->count(),
                $collections,
                Schedule::daySessions($now)->get(),
                Reservation::dayAgenda($now)->get(),
            ),
        ]);
    }

    private function shellData(Request $request): array
    {
        $role = $request->user()->role;
        // Pareho ang title sa navigation: "Dashboard" kay Admin, "Home" kay Resident.
        $title = $role === UserRole::Admin ? 'Dashboard' : 'Home';

        return [
            'roleLabel' => $role === UserRole::Admin ? 'Admin' : 'Resident',
            'navigation' => config('navigation.'.$role->value),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => $title, 'pageHeading' => $title,
        ];
    }
}
