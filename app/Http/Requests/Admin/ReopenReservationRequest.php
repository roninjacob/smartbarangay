<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Validation ng reopen (reason at confirmation). */
class ReopenReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reopen_reason');
        $this->merge(['reopen_reason' => is_string($reason) ? trim($reason) : $reason]);
    }

    public function rules(): array
    {
        return ['reopen_reason' => ['required', 'string', 'min:5', 'max:500'], 'pickup_date' => ['nullable', 'date_format:Y-m-d']];
    }

    public function attributes(): array
    {
        return ['reopen_reason' => 'reason', 'pickup_date' => 'pickup day'];
    }
}
