<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

/** Validation ng filters ng collections report. */
class CollectionReportRequest extends ReservationReportRequest
{
    protected $redirectRoute = 'admin.reports.collections';

    public function rules(): array
    {
        return [...parent::rules(), 'view' => ['sometimes', 'required', Rule::in(['valid', 'integrity'])]];
    }
}
