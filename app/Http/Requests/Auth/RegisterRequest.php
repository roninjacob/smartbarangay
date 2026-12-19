<?php

namespace App\Http\Requests\Auth;

use App\Rules\ResidentIdentityRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Validation ng register form ng resident. */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ResidentIdentityRules::normalize($this->all()));
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(\Illuminate\Support\Str::trim($this->email))]);
        }
    }

    public function rules(): array
    {
        return [
            ...ResidentIdentityRules::rules(),
            'email' => ['bail', 'required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
            // Sine-save bilang users.privacy_consented_at sa registration (hindi audit row, para hindi maharangan ang
            // cleanup ng unverified accounts).
            'privacy_consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return ['email.unique' => 'This email is already registered. Sign in or enter a different email.',
            'privacy_consent.accepted' => 'Read and agree to the Privacy Notice to create your account.'];
    }

    public function attributes(): array
    {
        return ['name' => 'full name', 'contact_number' => 'contact number'];
    }

    public function after(): array
    {
        return [ResidentIdentityRules::validateLength(...)];
    }
}
