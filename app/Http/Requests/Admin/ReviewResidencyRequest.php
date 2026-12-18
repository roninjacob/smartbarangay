<?php

namespace App\Http\Requests\Admin;

use App\Enums\ResidencyCorrectionField;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validation ng residency decision. */
class ReviewResidencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'residency_status' => ['required', Rule::in(['approved', 'needs_correction', 'rejected'])],
            'fields_to_fix' => ['nullable', 'array'],
            'fields_to_fix.*' => [Rule::enum(ResidencyCorrectionField::class)],
            'expected_residency_revision' => ['required', 'integer', 'min:0'],
            'resident_message' => [Rule::requiredIf($this->input('residency_status') !== ResidencyStatus::Approved->value), 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return list<string> The ticked fields, or "Other" when the message alone explains the correction. */
    public function correctionFields(): array
    {
        return array_values(array_unique($this->validated('fields_to_fix') ?? [])) ?: [ResidencyCorrectionField::Other->value];
    }
}
