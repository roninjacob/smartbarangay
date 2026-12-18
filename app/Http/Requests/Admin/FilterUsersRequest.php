<?php

namespace App\Http\Requests\Admin;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validation ng filters ng residents list. */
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
            'review' => ['nullable', Rule::in(array_keys(User::REVIEW_QUEUES))],
            'sitio' => ['nullable', 'regex:/\A(none|[1-9][0-9]{0,9})\z/']];
    }
}
