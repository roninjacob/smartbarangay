<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\View\Presenters\LandingPresenter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Landing page (public). */
class HomeController extends Controller
{
    /** Ipinapakita ang landing page kasama ang active na services. */
    public function __invoke(Request $request): View
    {
        return view('welcome', [
            'page' => new LandingPresenter($request->user(), (int) config('scheduling.max_days_ahead')),
            'services' => Service::active()->select(['id', 'name', 'description', 'fee_amount'])
                ->withCount('serviceRequirements')
                ->alphabetical()->paginate(12, ['*'], 'services_page')->fragment('services'),
            'activeServiceCount' => Service::active()->count(),
        ]);
    }
}
