<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Lumang Request Status pages (kasama na sa My Requests). Nandito pa ang routes para gumana pa ang lumang links sa
 * notifications, emails at bookmarks; redirect lang ang ginagawa.
 */
class RequestStatusController extends Controller
{
    /** Redirect papunta sa My Requests. */
    public function index(): RedirectResponse
    {
        return to_route('resident.reservations.index');
    }

    /** Redirect papunta sa details ng request. */
    public function show(Request $request, string $reservation): RedirectResponse
    {
        // Chine-check ang may-ari bago mag-redirect: 404 kapag hindi kanya o wala.
        $owned = $request->user()->reservations()->whereKey($reservation)->firstOrFail(['id']);

        return to_route('resident.reservations.show', array_filter(['reservation' => $owned->id, 'page' => $request->integer('page') ?: null]));
    }
}
