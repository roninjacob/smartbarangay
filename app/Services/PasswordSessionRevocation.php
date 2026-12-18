<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Tinatapos ang lahat ng session ng user kapag nagbago ang password. */
class PasswordSessionRevocation
{
    /** Reset ng guest na pinayagan ng broker: tinatapos ang lahat ng existing session nang hindi nagsa-sign in. */
    public function reset(User $user, string $password): void
    {
        $guard = Auth::guard('web');
        try {
            DB::transaction(function () use ($user, $password, $guard) {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                $locked->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
                // Kailangan ng logoutOtherDevices ang user sa guard. Hindi gumagawa ng login session ang setUser.
                $guard->setUser($locked);
                Auth::logoutOtherDevices($password);
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                        ->where('user_id', $locked->id)->delete();
                }
                $user->setRawAttributes($locked->getAttributes(), true);
            });
        } finally {
            // Hindi dapat makagawa ng bagong remembered login ang lumang remember cookie habang nagre-reset.
            Cookie::unqueue($guard->getRecallerName());
            $guard->forgetUser();
        }
    }
}
