<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\IdleSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Natitirang oras bago ang idle sign-out, para sa warning dialog. Na-apply na ng SignOutWhenIdle ang rules. */
class SessionActivityController extends Controller
{
    /** GET: background check na walang binabago. POST: "Stay signed in", totoong request. */
    public function __invoke(Request $request, IdleSession $idle): JsonResponse
    {
        return response()->json(['seconds_left' => $idle->secondsLeft($request)]);
    }
}
