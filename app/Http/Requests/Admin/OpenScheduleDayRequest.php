<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\OfficeHour;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Day panel: "Open this day" for a day that is not an office day (Morning and/or Afternoon). */
class OpenScheduleDayRequest extends FormRequest
{
    protected $errorBag = 'openSessions';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'sessions' => ['required', 'array', 'min:1', 'max:2'],
            'sessions.*' => ['required', 'string', 'distinct', 'in:'.implode(',', array_keys(OfficeHour::SESSIONS))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->day()->lt(CarbonImmutable::now('Asia/Manila')->startOfDay())) {
                $validator->errors()->add('sessions', 'Past days are view-only.');
            }
        }];
    }

    public function messages(): array
    {
        return ['sessions.required' => 'Choose Morning, Afternoon or both.'];
    }

    /** The route date; an impossible date (for example 2027-02-30) is a 404. */
    public function day(): CarbonImmutable
    {
        $value = (string) $this->route('date');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Manila');
        abort_unless($date && $date->format('Y-m-d') === $value, 404);

        return $date;
    }

    /** @return list<string> in day order */
    public function sessions(): array
    {
        return array_values(array_intersect(array_keys(OfficeHour::SESSIONS), $this->validated('sessions')));
    }
}
