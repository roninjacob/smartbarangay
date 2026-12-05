<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\ScheduleClosure;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveScheduleClosureRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 366;

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        // Each closure form shows its own errors; the calendar day panel's "Close this day" form has its own bag.
        $this->errorBag = match (true) {
            $this->input('type') === ScheduleClosure::TYPE_WEEKLY => 'weekly',
            $this->boolean('day_panel') => 'closeDay',
            default => 'closure',
        };
        $values = [];
        foreach (['type', 'start_date', 'end_date', 'reason'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:'.ScheduleClosure::TYPE_DATES.','.ScheduleClosure::TYPE_WEEKLY],
            'start_date' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'end_date' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'weekdays' => ['exclude_unless:type,'.ScheduleClosure::TYPE_WEEKLY, 'required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['exclude_unless:type,'.ScheduleClosure::TYPE_WEEKLY, 'required', 'integer', 'between:0,6', 'distinct'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $start = CarbonImmutable::parse($this->input('start_date'), 'Asia/Manila');
            if ($start->lt(CarbonImmutable::now('Asia/Manila')->startOfDay())) {
                $validator->errors()->add('start_date', 'A closure cannot start in the past. Choose today or a later date.');
            }
            if ($this->input('type') === ScheduleClosure::TYPE_DATES && $this->filled('end_date')
                && $start->diffInDays(CarbonImmutable::parse($this->input('end_date'), 'Asia/Manila')) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end_date', 'A closed date range can cover at most '.self::MAX_RANGE_DAYS.' days.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'weekdays.required' => 'Choose at least one weekday.',
            'reason.required' => 'Enter the reason residents will see.',
            'end_date.after_or_equal' => 'The end date must be the same as or later than the start date.',
        ];
    }

    /** A date closure without an end date closes one day. A weekly closure without an end date has no end. */
    public function closureData(): array
    {
        $data = $this->validated();
        $weekly = $data['type'] === ScheduleClosure::TYPE_WEEKLY;
        $weekdays = $weekly ? array_map('intval', $data['weekdays']) : null;
        if ($weekdays !== null) {
            sort($weekdays);
        }

        return [
            'type' => $data['type'], 'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? ($weekly ? null : $data['start_date']),
            'weekdays' => $weekdays, 'reason' => $data['reason'],
        ];
    }
}
