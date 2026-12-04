<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;
use App\Services\PaymentCollections;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function resident(Request $request): View
    {
        $reservations = $request->user()->reservations()->getQuery();
        $counts = Reservation::countsByStatus($reservations);

        return view('dashboards.resident', [
            ...$this->shellData($request),
            'counts' => $counts,
            'totalReservations' => array_sum($counts),
            'inProgress' => $counts[ReservationStatus::Pending->value]
                + $counts[ReservationStatus::UnderReview->value]
                + $counts[ReservationStatus::Approved->value],
            'recentReservations' => (clone $reservations)->with(['service', 'schedule'])->newestFirst()->limit(6)->get(),
        ]);
    }

    public function admin(Request $request): View
    {
        $counts = Reservation::countsByStatus(Reservation::query());
        $today = now('Asia/Manila')->toDateString();

        return view('dashboards.admin', [
            ...$this->shellData($request),
            'counts' => $counts,
            'totalReservations' => array_sum($counts),
            'needsAttention' => $counts[ReservationStatus::Pending->value]
                + $counts[ReservationStatus::UnderReview->value],
            'totalResidents' => User::residents()->count(),
            'collections' => app(PaymentCollections::class)->summary(),
            'todayReservations' => Reservation::onAppointmentDate($today)->count(),
            'recentReservations' => Reservation::with(['user', 'service', 'schedule'])->newestFirst()->limit(6)->get(),
        ]);
    }

    private function shellData(Request $request): array
    {
        $role = $request->user()->role;

        return [
            'roleLabel' => $role === UserRole::Admin ? 'Admin' : 'Resident',
            'navigation' => config('navigation.'.$role->value),
            'dashboardDate' => now('Asia/Manila'),
            'statuses' => ReservationStatus::cases(),
        ];
    }
}
