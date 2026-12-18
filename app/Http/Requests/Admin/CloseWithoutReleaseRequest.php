<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Validation ng "Close without release" (reason at confirmation). */
class CloseWithoutReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('close_reason');
        $this->merge(['close_reason' => is_string($reason) ? trim($reason) : $reason]);
    }

    public function rules(): array
    {
        return ['close_reason' => ['required', 'string', 'min:10', 'max:500'],
            'expected_status' => ['required', 'string'], 'confirm_close_without_release' => ['required', 'accepted']];
    }

    public function attributes(): array
    {
        return ['close_reason' => 'reason', 'confirm_close_without_release' => 'confirmation'];
    }
}
