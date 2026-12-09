<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Services\ActivityRecorder;
use App\Support\ActivityEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    /**
     * Change the signed-in user's password. Other browsers are signed out: their sessions keep the old password
     * hash (AuthenticateSession compares it on every request) and their "remember me" token is rotated.
     */
    public function update(ChangePasswordRequest $request, ActivityRecorder $activity): RedirectResponse
    {
        $user = $request->user();
        $password = $request->validated('password');

        DB::transaction(function () use ($request, $user, $password, $activity) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            // Re-stores this browser's password hash and "remember me" cookie, so only this browser stays signed in.
            Auth::guard('web')->logoutOtherDevices($password);
            $activity->security(ActivityEvents::PASSWORD_CHANGED, $request, $user->id, $user->id, ['other_devices_signed_out' => true]);
        });
        $request->session()->regenerate();

        return to_route($user->role->value.'.profile.edit')->withFragment('password-heading')
            ->with('status', 'Password changed. You were signed out on your other devices.');
    }
}
