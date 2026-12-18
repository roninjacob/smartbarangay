<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\ScheduleOpenDay;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Validation ng open day. */
class SaveScheduleOpenDayRequest extends FormRequest
{
    protected $errorBag = 'openDay';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['date', 'reason'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'date' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $date = CarbonImmutable::parse($this->input('date'), 'Asia/Manila');
            if ($date->lt(CarbonImmutable::now('Asia/Manila')->startOfDay())) {
                $validator->errors()->add('date', 'An open day cannot be in the past. Choose today or a later date.');
            } elseif (ScheduleOpenDay::between($date, $date)->exists()) {
                $validator->errors()->add('date', 'This date is already an open day.');
            }
        }];
    }

    public function openDayData(): array
    {
        $data = $this->validated();

        return ['date' => $data['date'], 'reason' => ($data['reason'] ?? '') !== '' ? $data['reason'] : null];
    }
}
