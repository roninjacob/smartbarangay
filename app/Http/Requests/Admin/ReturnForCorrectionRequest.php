<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReturnForCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['correction_message' => ['required', 'string', 'min:10', 'max:1000'], 'expected_status' => ['required', 'string']];
    }

    public function attributes(): array
    {
        return ['correction_message' => 'message'];
    }
}
