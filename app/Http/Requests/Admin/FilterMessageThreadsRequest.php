<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\MessageThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterMessageThreadsRequest extends FormRequest
{
    protected $redirectRoute = 'admin.messages.index';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return ['filter' => ['nullable', Rule::in(array_keys(MessageThread::FILTERS))]];
    }
}
