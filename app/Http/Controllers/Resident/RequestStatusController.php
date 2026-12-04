<?php

namespace App\Http\Controllers\Resident;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RequestStatusController extends Controller
{
    public function index(Request $request): View
    {
        return view('resident.request-status.index', [...$this->shellData('Request Status'),
            'reservations' => $request->user()->reservations()->with(['service', 'schedule'])->recentlyUpdated()->paginate(10)]);
    }

    public function show(Request $request, string $reservation): View
    {
        $owned = $request->user()->reservations()->whereKey($reservation)->firstOrFail();
        $owned->load(['service', 'schedule']);

        return view('resident.request-status.show', [...$this->shellData('Request #'.$owned->id), 'reservation' => $owned,
            'histories' => $owned->residentVisibleHistories($request->user())->paginate(10),
            'steps' => array_values(array_filter(ReservationStatus::cases(), fn ($status) => ! in_array($status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true)))]);
    }

    private function shellData(string $heading): array
    {
        return ['roleLabel' => 'Resident', 'navigation' => config('navigation.resident'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'Request Status'];
    }
}
