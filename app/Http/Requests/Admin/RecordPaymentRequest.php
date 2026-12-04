<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** The amount always comes from the reservation's fee snapshot; any posted money fields are refused. */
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
