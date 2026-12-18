<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Services\ResidentCorrections;
use App\Services\SavedDocumentFields;
use App\View\Presenters\DetailFormPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Binabago ng resident ang sagot at files ng sarili niyang Pending na request. */
class RequestCorrectionController extends Controller
{
    /** Form para baguhin ang request. */
    public function edit(Request $request, int $reservation, ResidentCorrections $corrections, SavedDocumentFields $fields): View|RedirectResponse
    {
        $owned = $request->user()->reservations()->with(['service', 'requirementSnapshots', 'attachments', 'documentAnswers'])->findOrFail($reservation);
        if ($block = $corrections->editBlock($owned)) {
            return to_route('resident.reservations.show', $owned)->withErrors(['correction' => $block]);
        }
        $hasDetails = (bool) $owned->document_template_snapshot;

        return view('resident.reservations.edit', ['roleLabel' => 'Resident', 'navigation' => config('navigation.resident'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Correct my request', 'pageHeading' => 'Correct my request', 'pageSection' => 'My Requests', 'reservation' => $owned,
            'officeMessage' => $owned->correctionMessage(),
            'form' => $hasDetails ? new DetailFormPresenter($fields->for($owned), $fields->profileValues($owned, $request->user())) : null,
            'version' => $fields->version($owned), 'files' => $owned->attachments->keyBy('reservation_requirement_id')]);
    }

    /** Sine-save ang binago at sinasabihan ang office. */
    public function update(Request $request, int $reservation, ResidentCorrections $corrections): RedirectResponse
    {
        $version = $request->validate(['version' => ['required', 'string', 'size:64']])['version'];
        $corrections->save($request->user(), $reservation, $request, $version);

        return to_route('resident.reservations.show', $reservation)->with('status', 'Saved. The office was told and will review your request.');
    }
}
