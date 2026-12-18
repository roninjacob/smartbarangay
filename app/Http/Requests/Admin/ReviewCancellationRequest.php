<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Validation ng decision sa cancellation request. */
class ReviewCancellationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['decision' => ['required', 'in:approved,declined'],
            'decision_message' => ['required', 'string', 'max:1000'], 'expected_status' => ['required', 'string'], 'confirm_review' => ['required', 'accepted']];
    }
}
