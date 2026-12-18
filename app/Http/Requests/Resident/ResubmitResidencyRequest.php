<?php

namespace App\Http\Requests\Resident;

use App\Enums\UserRole;
use App\Models\ResidencyResubmission;
use Illuminate\Foundation\Http\FormRequest;

/** Validation ng pagpasa ulit ng residency. */
class ResubmitResidencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Resident;
    }

    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:'.ResidencyResubmission::NOTE_LENGTH]];
    }
}
