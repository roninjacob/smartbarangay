<?php

namespace App\Http\Requests\Admin;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterUsersRequest extends FormRequest
{
    protected $redirectRoute = 'admin.users.index';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'verification' => ['nullable', Rule::in(['verified', 'unverified'])],
            'residency' => ['nullable', Rule::enum(ResidencyStatus::class)],
            'sitio' => ['nullable', 'regex:/\A(none|[1-9][0-9]{0,9})\z/']];
    }
}
