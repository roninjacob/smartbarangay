<?php

namespace App\Http\Requests\Resident;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/** Validation ng "Got it" sa pop-up ng notices. */
class AcknowledgeNoticesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Resident;
    }

    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'max:50'], 'ids.*' => ['uuid']];
    }
}
