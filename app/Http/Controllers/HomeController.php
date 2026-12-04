<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('welcome', [
            'services' => Service::active()->select(['id', 'name', 'description', 'fee_amount'])
                ->withCount('serviceRequirements')
                ->alphabetical()->paginate(12, ['*'], 'services_page')->fragment('services'),
            'activeServiceCount' => Service::active()->count(),
        ]);
    }
}
