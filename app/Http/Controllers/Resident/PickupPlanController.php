<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Services\PickupPlans;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Will you come?" sa sariling request ng resident. 404 kapag request ng iba (PickupPlans). */
class PickupPlanController extends Controller
{
    /** Sine-save ang sagot (oo, hindi, o ibang araw). */
    public function answer(Request $request, int $reservation, PickupPlans $plans): RedirectResponse
    {
        $coming = (bool) $request->validate(['coming' => ['required', 'boolean']])['coming'];
        $plans->answer($request->user(), $reservation, $coming);

        return $this->back($reservation, $coming ? 'Thank you! We will expect you.' : 'Thank you for telling us. Please choose what to do next.');
    }

    /** Sine-save ang ibang araw na pinili ng resident. */
    public function chooseDay(Request $request, int $reservation, PickupPlans $plans): RedirectResponse
    {
        $date = $request->validate(['pickup_date' => ['required', 'date_format:Y-m-d']], attributes: ['pickup_date' => 'date'])['pickup_date'];
        $plans->chooseDay($request->user(), $reservation, $date);

        return $this->back($reservation, 'Saved. We will expect you on '.CarbonImmutable::parse($date)->format('F j, Y').'.');
    }

    private function back(int $reservation, string $message): RedirectResponse
    {
        return redirect(route('resident.reservations.show', $reservation).'#pickup-plan')->with('status', $message);
    }
}
