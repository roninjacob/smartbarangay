<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class FilterSchedulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'view' => ['sometimes', 'required', 'in:upcoming,past'],
            'status' => ['nullable', 'in:active,inactive'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }

    public function messages(): array
    {
        return [
            'to.after_or_equal' => 'Through date must be on or after From date.',
            'from.date_format' => 'Choose a valid From date.',
            'to.date_format' => 'Choose a valid Through date.',
        ];
    }
}
