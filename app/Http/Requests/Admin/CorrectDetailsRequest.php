<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** The details themselves are checked with the rules saved with the request (SavedDocumentFields). */
class CorrectDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['details' => ['required', 'array'], 'version' => ['required', 'string', 'size:64'],
            'correction_reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    public function attributes(): array
    {
        return ['correction_reason' => 'reason'];
    }
}
