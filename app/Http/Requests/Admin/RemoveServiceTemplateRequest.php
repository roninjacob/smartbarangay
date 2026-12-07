<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Removal needs an explicit confirmation and the exact template revision the admin saw. */
class RemoveServiceTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['confirm_removal' => ['required', 'accepted'], 'template_id' => ['required', 'integer'], 'template_revision' => ['required', 'string', 'size:64'],
            // The guided setup returns to its document step; without it the edit page opens, as before.
            'next' => ['nullable', 'in:document']];
    }
}
