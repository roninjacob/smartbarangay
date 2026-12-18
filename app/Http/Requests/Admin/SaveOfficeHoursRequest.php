<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\OfficeHour;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Office hours card: anong araw bukas, anong sessions, oras ng sessions at ilang tao bawat session. */
class SaveOfficeHoursRequest extends FormRequest
{
    protected $errorBag = 'officeHours';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['morning_start', 'morning_end', 'afternoon_start', 'afternoon_end', 'capacity'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'morning_start' => ['bail', 'required', 'string', 'date_format:H:i'],
            'morning_end' => ['bail', 'required', 'string', 'date_format:H:i'],
            'afternoon_start' => ['bail', 'required', 'string', 'date_format:H:i'],
            'afternoon_end' => ['bail', 'required', 'string', 'date_format:H:i'],
            'capacity' => ['required', 'integer', 'min:1', 'max:'.OfficeHour::MAX_CAPACITY],
            'days' => ['sometimes', 'array:'.implode(',', array_keys(OfficeHour::WEEK))],
            'days.*' => ['array:open,morning,afternoon,capacity'],
            'days.*.open' => ['sometimes', 'boolean'],
            'days.*.morning' => ['sometimes', 'boolean'],
            'days.*.afternoon' => ['sometimes', 'boolean'],
            'days.*.capacity' => ['nullable', 'integer', 'min:1', 'max:'.OfficeHour::MAX_CAPACITY],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            // Dahil strict na HH:MM ang validation sa taas, ligtas ikumpara bilang text.
            if ($this->input('morning_end') <= $this->input('morning_start')) {
                $validator->errors()->add('morning_end', 'The morning must end after it starts.');
            } elseif ($this->input('morning_start') >= '12:00') {
                $validator->errors()->add('morning_start', 'The morning must start before 12:00 noon.');
            }
            if ($this->input('afternoon_end') <= $this->input('afternoon_start')) {
                $validator->errors()->add('afternoon_end', 'The afternoon must end after it starts.');
            } elseif ($this->input('afternoon_start') < '12:00') {
                $validator->errors()->add('afternoon_start', 'The afternoon must start at 12:00 noon or later.');
            }
            if ($this->input('morning_end') > $this->input('afternoon_start')) {
                $validator->errors()->add('morning_end', 'The morning must end before or when the afternoon starts.');
            }
            foreach (OfficeHour::WEEK as $day => $name) {
                if ($this->dayOpen($day) && ! $this->sessionOn($day, OfficeHour::MORNING) && ! $this->sessionOn($day, OfficeHour::AFTERNOON)) {
                    $validator->errors()->add('days.'.$day, 'Choose Morning, Afternoon or both for '.$name.'.');
                }
            }
            if ($validator->errors()->isEmpty() && $this->officeHoursData() === []) {
                $validator->errors()->add('days', 'Open at least one session.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            '*.date_format' => 'Enter a time in HH:MM format.',
            'capacity.min' => 'People per session must be at least 1.',
            'capacity.max' => 'People per session can be at most '.OfficeHour::MAX_CAPACITY.'.',
            'days.*.capacity.min' => 'A day\'s number of people must be at least 1.',
            'days.*.capacity.max' => 'A day\'s number of people can be at most '.OfficeHour::MAX_CAPACITY.'.',
        ];
    }

    /** @return list<array{weekday: int, session: string, start_time: string, end_time: string, capacity: int}> */
    public function officeHoursData(): array
    {
        $rows = [];
        foreach (array_keys(OfficeHour::WEEK) as $day) {
            if (! $this->dayOpen($day)) {
                continue;
            }
            $capacity = filled($this->input('days.'.$day.'.capacity')) ? (int) $this->input('days.'.$day.'.capacity') : (int) $this->input('capacity');
            foreach (array_keys(OfficeHour::SESSIONS) as $session) {
                if ($this->sessionOn($day, $session)) {
                    $rows[] = ['weekday' => $day, 'session' => $session, 'start_time' => $this->input($session.'_start').':00',
                        'end_time' => $this->input($session.'_end').':00', 'capacity' => $capacity];
                }
            }
        }

        return $rows;
    }

    private function dayOpen(int $day): bool
    {
        return $this->boolean('days.'.$day.'.open');
    }

    private function sessionOn(int $day, string $session): bool
    {
        return $this->boolean('days.'.$day.'.'.$session);
    }
}
