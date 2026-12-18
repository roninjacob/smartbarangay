<?php

namespace App\Http\Requests\Resident;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/** Validation ng email preferences. */
class UpdateEmailPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Resident;
    }

    /** Hindi pinapadala ang hindi naka-check na checkbox, ibig sabihin "off". */
    public function rules(): array
    {
        return ['email_reminders' => ['sometimes', 'boolean'], 'email_office_messages' => ['sometimes', 'boolean']];
    }
}
