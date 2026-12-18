<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Validation ng cancel ng office (reason at confirmation). */
class OfficeCancelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:500'],
            'expected_status' => ['required', 'string'], 'confirm_office_cancel' => ['required', 'accepted']];
    }
}
