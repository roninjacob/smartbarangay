<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/** Validation ng pangalan ng officials. */
class UpdateBarangayOfficialsRequest extends FormRequest
{
    protected $errorBag = 'officials';

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->role === UserRole::Admin && $user->is_active && $user->hasVerifiedEmail();
    }

    public function rules(): array
    {
        return [
            'punong_barangay_name' => ['required', 'string', 'max:120'],
            'barangay_secretary_name' => ['required', 'string', 'max:120'],
        ];
    }

    /** Bumabalik sa officials card para makita ang messages. */
    protected function getRedirectUrl(): string
    {
        return route('admin.settings.edit').'#barangay-officials';
    }

    public function attributes(): array
    {
        return ['punong_barangay_name' => 'Punong Barangay name', 'barangay_secretary_name' => 'Barangay Secretary name'];
    }
}
