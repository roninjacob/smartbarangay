<?php

namespace App\Http\Controllers\Resident;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\FilterReservationsRequest;
use App\Models\Reservation;
use App\Services\ReservationFollowups;
use App\Services\ReservationPayments;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationViewController extends Controller
{
    public function index(FilterReservationsRequest $request): View
    {
        $filters = $request->validated();
        $reservations = $request->user()->reservations()->with(['service', 'schedule'])
            ->inResidentView($filters['view'] ?? 'all')
            ->withStatus($filters['status'] ?? null)
            ->searchServiceOrNumber(trim($filters['search'] ?? ''))
            ->newestFirst()->paginate(10)->withQueryString();

        return view('resident.reservations.index', [
            ...$this->shellData('My Reservations'), 'filters' => $filters, 'statuses' => ReservationStatus::cases(),
            'reservations' => $reservations,
        ]);
    }

    public function show(Request $request, string $reservation): View
    {
        // Scope the lookup before loading related information. Foreign and missing IDs both return 404.
        $ownedReservation = $request->user()->reservations()->whereKey($reservation)->firstOrFail();
        $ownedReservation->load(['service.serviceRequirements', 'schedule', 'attachments.requirementSnapshot', 'requirementSnapshots', 'documentAnswers', 'document.generator', 'payment', 'qrTicket']);

        return view('resident.reservations.show', [
            ...$this->shellData('Request #'.$ownedReservation->id), 'reservation' => $ownedReservation,
            'residentMessage' => $this->officeMessage($ownedReservation),
            'paymentStatus' => app(ReservationPayments::class)->status($ownedReservation),
        ]);
    }

    /** Office message for Rejected, and for Cancelled only when the office cancelled it ("Cancel by office"). */
    private function officeMessage(Reservation $reservation): ?string
    {
        if (! in_array($reservation->status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true)) {
            return null;
        }
        $latest = $reservation->latestHistoryTo($reservation->status, ['notes', 'resident_message']);
        if ($reservation->status === ReservationStatus::Cancelled && $latest?->notes !== ReservationFollowups::OFFICE_CANCELLED) {
            return null;
        }

        return $latest?->resident_message;
    }

    private function shellData(string $heading): array
    {
        return [
            'roleLabel' => 'Resident', 'navigation' => config('navigation.resident'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => $heading,
            'pageHeading' => $heading, 'pageSection' => 'My Reservations',
        ];
    }
}
