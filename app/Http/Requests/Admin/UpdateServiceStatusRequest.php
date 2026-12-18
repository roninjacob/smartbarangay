<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/** Validation ng pag-on/off ng service. */
class UpdateServiceStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean'], 'next' => ['nullable', 'in:review']];
    }
}
