<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\ScheduleClosure;
use App\Services\ClosedDayBookings;
use App\Services\ScheduleCalendarChanges;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Validation ng pagsara ng mga araw. */
class SaveScheduleClosureRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 366;

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        // May sariling errors ang "Close these days" (Holidays card) at ang "Close this day" ng day panel.
        $this->errorBag = $this->boolean('day_panel') ? 'closeDay' : 'closure';
        $values = [];
        foreach (['start_date', 'end_date', 'reason'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            // Hindi na dito ginagawa ang lingguhang closures (office hours na ang bahala sa regular na saradong araw).
            'type' => ['sometimes', 'string', 'in:'.ScheduleClosure::TYPE_DATES],
            'start_date' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'end_date' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:start_date'],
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
            if ($this->filled('end_date')
                && $start->diffInDays(CarbonImmutable::parse($this->input('end_date'), 'Asia/Manila')) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end_date', 'A closed date range can cover at most '.self::MAX_RANGE_DAYS.' days.');
            }
            // Babasahin ng residents na na-cancel ang reason na ito, kaya hindi puwedeng isang salita lang.
            if ($validator->errors()->isEmpty() && mb_strlen($this->input('reason')) < ClosedDayBookings::MIN_REASON
                && app(ScheduleCalendarChanges::class)->closureImpact($this->closure($this->all()))['cancel']->isNotEmpty()) {
                $validator->errors()->add('reason', 'Residents are booked on these days and will read this reason. Write at least '.ClosedDayBookings::MIN_REASON.' characters.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Enter the reason residents will see.',
            'end_date.after_or_equal' => 'The end date must be the same as or later than the start date.',
        ];
    }

    /**
     * Date range ang closures; kapag walang end date, isang araw lang ang sarado. (Gumagana pa rin ang lumang
     * lingguhang closures.)
     */
    public function closureData(): array
    {
        return $this->closure($this->validated());
    }

    private function closure(array $data): array
    {
        return ['type' => ScheduleClosure::TYPE_DATES, 'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? $data['start_date'], 'weekdays' => null, 'reason' => $data['reason']];
    }
}
