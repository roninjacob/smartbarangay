<?php

namespace App\Http\Requests\Admin;

/** Validation ng pag-mark na Ready for Pickup ng mga na-print. */
class MarkPrintedReadyRequest extends PrintDayRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1'],
            'confirm_signed' => ['required', 'accepted']];
    }

    public function messages(): array
    {
        return ['ids.required' => 'There is no printed certificate to mark.',
            'confirm_signed.*' => 'Tick "Printed and signed" first.'];
    }

    /** @return list<int> */
    public function reservationIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('ids'))));
    }
}
