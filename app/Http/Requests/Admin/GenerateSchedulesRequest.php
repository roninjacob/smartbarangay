<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GenerateSchedulesRequest extends FormRequest
{
    public const MAX_DAYS = 92;

    public const SLOT_MINUTES = [15, 30, 60];

    protected $errorBag = 'generate';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        // The calendar day panel's "Add slots for this day" form shows its own errors.
        if ($this->boolean('day_panel')) {
            $this->errorBag = 'daySlots';
        }
        $values = [];
        foreach (['start_date', 'end_date', 'start_time', 'end_time', 'slot_minutes', 'capacity'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'start_date' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'end_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['required', 'integer', 'between:0,6', 'distinct'],
            'start_time' => ['bail', 'required', 'string', 'date_format:H:i'],
            'end_time' => ['bail', 'required', 'string', 'date_format:H:i'],
            'slot_minutes' => ['required', 'integer', 'in:'.implode(',', self::SLOT_MINUTES)],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $from = CarbonImmutable::parse($this->input('start_date'), 'Asia/Manila');
            if ($from->lt(CarbonImmutable::now('Asia/Manila')->startOfDay())) {
                $validator->errors()->add('start_date', 'Choose today or a later date (Philippine time).');
            }
            if ($from->diffInDays(CarbonImmutable::parse($this->input('end_date'), 'Asia/Manila')) + 1 > self::MAX_DAYS) {
                $validator->errors()->add('end_date', 'Generate at most '.self::MAX_DAYS.' days at a time.');
            }
            // Strict HH:MM validation above makes lexical comparison safe.
            if ($this->input('end_time') <= $this->input('start_time')) {
                $validator->errors()->add('end_time', 'The end time must be later than the start time.');
            } elseif ($this->minutes('end_time') - $this->minutes('start_time') < (int) $this->input('slot_minutes')) {
                $validator->errors()->add('end_time', 'The time range is shorter than one slot.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'weekdays.required' => 'Choose at least one weekday.',
            'start_time.date_format' => 'Enter a valid start time in HH:MM format.',
            'end_time.date_format' => 'Enter a valid end time in HH:MM format.',
            'slot_minutes.in' => 'Choose a slot length of 15, 30 or 60 minutes.',
        ];
    }

    /** @return array{start_date: string, end_date: string, weekdays: list<int>, start_time: string, end_time: string, slot_minutes: int, capacity: int} */
    public function generationData(): array
    {
        $data = $this->validated();

        return [
            'start_date' => $data['start_date'], 'end_date' => $data['end_date'],
            'weekdays' => array_values(array_unique(array_map('intval', $data['weekdays']))),
            'start_time' => $data['start_time'], 'end_time' => $data['end_time'],
            'slot_minutes' => (int) $data['slot_minutes'], 'capacity' => (int) $data['capacity'],
        ];
    }

    private function minutes(string $field): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $this->input($field)));

        return $hour * 60 + $minute;
    }
}
