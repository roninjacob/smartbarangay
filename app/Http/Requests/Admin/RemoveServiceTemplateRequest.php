<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Kailangan ng confirmation at ng eksaktong revision ng PDF na nakita ni admin bago tanggalin. */
class RemoveServiceTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['confirm_removal' => ['required', 'accepted'], 'template_id' => ['required', 'integer'], 'template_revision' => ['required', 'string', 'size:64'],
            // Bumabalik ang guided setup sa document step; kapag wala, edit page ang bubukas.
            'next' => ['nullable', 'in:document']];
    }
}
