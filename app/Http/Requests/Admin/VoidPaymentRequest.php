<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Validation ng pag-void ng bayad (password ni admin at reason). */
class VoidPaymentRequest extends FormRequest
{
    protected $dontFlash = ['current_password'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['payment_id' => ['required', 'integer'], 'void_reason' => ['required', 'string', 'min:5', 'max:500'],
            'current_password' => ['required', 'string', 'max:72', 'current_password:web']];
    }

    public function messages(): array
    {
        return ['current_password.current_password' => 'Your password is not correct.'];
    }

    public function attributes(): array
    {
        return ['void_reason' => 'reason', 'current_password' => 'password'];
    }
}
