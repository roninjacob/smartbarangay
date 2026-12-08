<?php

namespace App\Http\Requests\Admin;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Services\ReservationActivityTimeline;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterReservationLogsRequest extends FormRequest
{
    protected $redirectRoute = 'admin.reservation-logs.index';

    /** Date presets; no period means all time. */
    public const PERIODS = ['today', 'week', 'month', 'last_month', 'year', 'custom'];

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        $custom = $this->input('period') !== 'custom';

        return ['search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(array_keys(ReservationActivityTimeline::TYPES))],
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'start' => [Rule::excludeIf($custom), 'required', 'date_format:Y-m-d'],
            'end' => [Rule::excludeIf($custom), 'required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'status' => ['nullable', Rule::enum(ReservationStatus::class)],
            'actor' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Admin->value)]];
    }
}
