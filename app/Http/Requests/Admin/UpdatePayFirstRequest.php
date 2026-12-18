<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Validation ng pay first (on/off at note). */
class UpdatePayFirstRequest extends FormRequest
{
    protected $errorBag = 'payFirst';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['pay_first' => ['required', 'boolean'], 'pay_first_note' => ['nullable', 'string', 'max:500']];
    }

    public function attributes(): array
    {
        return ['pay_first_note' => 'note'];
    }
}
