<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Services\ActivityRecorder;
use App\Support\ActivityEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Change password sa Profile page. */
class PasswordController extends Controller
{
    /**
     * Pinapalitan ang password ng naka-login na user. Nasa-sign out ang ibang browsers: luma pa ang password hash sa
     * sessions nila (chine-check ng AuthenticateSession bawat request) at pinapalitan ang "remember me" token nila.
     */
    public function update(ChangePasswordRequest $request, ActivityRecorder $activity): RedirectResponse
    {
        $user = $request->user();
        $password = $request->validated('password');

        DB::transaction(function () use ($request, $user, $password, $activity) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            // Sine-save ulit ang password hash at "remember me" cookie ng browser na ito, kaya ito lang ang naiiwang
            // naka-sign in.
            Auth::guard('web')->logoutOtherDevices($password);
            $activity->security(ActivityEvents::PASSWORD_CHANGED, $request, $user->id, $user->id, ['other_devices_signed_out' => true]);
        });
        $request->session()->regenerate();

        return to_route($user->role->value.'.profile.edit')->withFragment('password-heading')
            ->with('status', 'Password changed. You were signed out on your other devices.');
    }
}
