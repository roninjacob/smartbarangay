<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Laging galing sa fee snapshot ng request ang halaga; tinatanggihan ang kahit anong pinadalang halaga. */
class RecordPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['confirm_payment' => ['required', 'accepted'], 'amount' => ['prohibited'],
            'fee_snapshot' => ['prohibited'], 'recorded_by' => ['prohibited'], 'paid_at' => ['prohibited'],
            'reservation_id' => ['prohibited'], 'payment_method' => ['prohibited']];
    }
}
