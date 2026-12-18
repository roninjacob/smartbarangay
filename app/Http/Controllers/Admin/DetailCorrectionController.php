<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CorrectDetailsRequest;
use App\Http\Requests\Admin\ReplaceCertificateRequest;
use App\Models\Reservation;
use App\Services\CertificateCorrections;
use App\Services\SavedDocumentFields;
use App\View\Presenters\DetailFormPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Correct details" at "Reprint without changes" ng certificate. */
class DetailCorrectionController extends Controller
{
    /** Form para itama ang details ng na-print na certificate. */
    public function edit(Request $request, Reservation $reservation, CertificateCorrections $corrections, SavedDocumentFields $fields): View|RedirectResponse
    {
        if ($block = $corrections->block($reservation)) {
            return to_route('admin.reservations.show', $reservation)->withErrors(['correction' => $block]);
        }
        // Pinupuno lang ng "Use current profile" ang form; si admin pa rin ang magche-check at magse-save.
        $fromProfile = $request->query('from') === 'profile';

        return view('admin.reservations.correct-details', ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Correct details', 'pageHeading' => 'Correct details', 'pageSection' => 'Requests', 'reservation' => $reservation,
            'form' => new DetailFormPresenter($fields->for($reservation), $fromProfile ? $fields->profileValues($reservation, $reservation->user) : []),
            'fromProfile' => $fromProfile, 'version' => $fields->version($reservation),
            'replaces' => $reservation->document()->exists(), 'canReprint' => $corrections->reprintBlock($reservation) === null]);
    }

    /** Sine-save ang tamang details, vino-void ang luma at gumagawa ng bagong certificate. */
    public function update(CorrectDetailsRequest $request, Reservation $reservation, CertificateCorrections $corrections): RedirectResponse
    {
        $replaced = $corrections->correct($request->user(), $reservation, $request->input('details'), $request->validated('version'), $request->validated('correction_reason'));

        return $this->back($reservation, $replaced ? 'Details corrected. The old certificate is void and the new one is ready to print.'
            : 'Details corrected. The certificate will use them.');
    }

    /** Nagpi-print ulit nang walang binago (halimbawa nasira ang papel), may reason. */
    public function reprint(ReplaceCertificateRequest $request, Reservation $reservation, CertificateCorrections $corrections): RedirectResponse
    {
        $corrections->reprint($request->user(), $reservation, $request->validated('reprint_reason'));

        return $this->back($reservation, 'The old certificate is void. The new one is ready to print.');
    }

    private function back(Reservation $reservation, string $message): RedirectResponse
    {
        return redirect(route('admin.reservations.show', $reservation).'#certificate-heading')->with('status', $message);
    }
}
