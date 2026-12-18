<?php

namespace App\Http\Controllers\Resident;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\CancelReservationRequest;
use App\Services\AccountEligibility;
use App\Services\ReservationFollowups;
use App\Services\ReservationNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Pag-cancel ng resident sa sarili niyang Pending na request. */
class ReservationCancellationController extends Controller
{
    /** Kina-cancel ang request kasama ang reason. */
    public function __invoke(CancelReservationRequest $request, string $reservation): RedirectResponse
    {
        DB::transaction(function () use ($request, $reservation) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Resident);
            // Parehong row lock gaya ng processing ni admin; kung sino ang mauna, iyon ang masusunod.
            $owned = $request->user()->reservations()->whereKey($reservation)->lockForUpdate()->firstOrFail();
            if (! $owned->status->canBeCancelledByResident()) {
                throw ValidationException::withMessages(['reason' => 'Only a Pending reservation can be cancelled. Review the current request status.']);
            }
            $owned->update(['status' => ReservationStatus::Cancelled]);
            $history = $owned->statusHistories()->create(['from_status' => ReservationStatus::Pending,
                'to_status' => ReservationStatus::Cancelled, 'changed_by' => $request->user()->id,
                'notes' => $request->validated('reason'), 'changed_at' => now()]);
            app(ReservationFollowups::class)->closePendingCancellation($owned, $request->user(), 'the request was cancelled');
            app(ReservationNotifications::class)->record('cancelled', $owned, $history);
        });

        return to_route('resident.reservations.show', $reservation)->with('status', 'Reservation cancelled. Your request and cancellation history have been preserved.');
    }
}
