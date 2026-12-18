<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Validation ng change password (kasalukuyan at bagong password). */
class ChangePasswordRequest extends FormRequest
{
    /** Sa loob ng Change password card lumalabas ang errors, hindi sa tabi ng profile fields. */
    protected $errorBag = 'passwordChange';

    public function authorize(): bool
    {
        return $this->user()?->role === ($this->routeIs('admin.profile.*') ? UserRole::Admin : UserRole::Resident);
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:72', 'current_password:web'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults(), 'different:current_password'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.different' => 'Choose a new password that is different from your current one.',
            'password.confirmed' => 'The new passwords do not match.',
        ];
    }

    public function attributes(): array
    {
        return ['current_password' => 'current password', 'password' => 'new password'];
    }
}
