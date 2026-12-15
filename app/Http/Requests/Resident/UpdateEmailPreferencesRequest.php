<?php

namespace App\Http\Requests\Resident;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEmailPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Resident;
    }

    /** An unticked checkbox is not sent and means "off". */
    public function rules(): array
    {
        return ['email_reminders' => ['sometimes', 'boolean'], 'email_office_messages' => ['sometimes', 'boolean']];
    }
}
