<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\IdleSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Time left before the idle sign-out, for the warning dialog. SignOutWhenIdle has already applied its rules. */
class SessionActivityController extends Controller
{
    /** GET: a background check that changes nothing. POST: "Stay signed in", a real request. */
    public function __invoke(Request $request, IdleSession $idle): JsonResponse
    {
        return response()->json(['seconds_left' => $idle->secondsLeft($request)]);
    }
}
