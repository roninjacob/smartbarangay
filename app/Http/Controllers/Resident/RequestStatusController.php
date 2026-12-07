<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The former Request Status pages (06D merged them into My Requests). The routes stay so links in old
 * notifications, emails and bookmarks keep working; they only redirect.
 */
class RequestStatusController extends Controller
{
    public function index(): RedirectResponse
    {
        return to_route('resident.reservations.index');
    }

    public function show(Request $request, string $reservation): RedirectResponse
    {
        // Ownership is checked before redirecting: foreign and missing IDs return 404 here, as before.
        $owned = $request->user()->reservations()->whereKey($reservation)->firstOrFail(['id']);

        return to_route('resident.reservations.show', array_filter(['reservation' => $owned->id, 'page' => $request->integer('page') ?: null]));
    }
}
