<?php

namespace App\Http\Controllers\Resident;

use App\Enums\ResidencyPendingReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\ResubmitResidencyRequest;
use App\Services\ResidencyResubmissions;
use Illuminate\Http\RedirectResponse;

/** "Submit for review" after corrections and "Request review again" after a rejection. */
class ResidencyReviewController extends Controller
{
    public function store(ResubmitResidencyRequest $request, ResidencyResubmissions $resubmissions): RedirectResponse
    {
        $sent = $resubmissions->submit($request->user(), $request->validated('note'));

        return redirect()->to(route('resident.profile.edit').'#residency')->with('status', $sent->kind === ResidencyPendingReason::ReviewRequested
            ? 'Your request for another review was sent to the barangay office.' : 'Your corrected profile was sent to the barangay office for review.');
    }
}
