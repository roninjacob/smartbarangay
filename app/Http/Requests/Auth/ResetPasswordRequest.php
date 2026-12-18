<?php

namespace App\Http\Requests\Auth;

use Illuminate\Validation\Rules\Password;

/** Validation ng reset password form. */
class ResetPasswordRequest extends PasswordResetLinkRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
        ];
    }
}
