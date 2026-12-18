<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validation at period ng reservation report. */
class ReservationReportRequest extends FormRequest
{
    protected $redirectRoute = 'admin.reports.reservations';

    /**
     * Mga period ng report. Ang unang anim ay preset buttons; valid pa rin ang Yesterday at Specific Date para sa
     * links.
     */
    public const MODES = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Last month',
        'year' => 'This year', 'custom' => 'Custom', 'yesterday' => 'Yesterday', 'date' => 'Specific date'];

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'period' => ['sometimes', 'required', Rule::in(array_keys(self::MODES))],
            'date' => [Rule::excludeIf($this->input('period', 'month') !== 'date'), 'required', 'date_format:Y-m-d'],
            'start' => [Rule::excludeIf($this->input('period', 'month') !== 'custom'), 'required', 'date_format:Y-m-d'],
            'end' => [Rule::excludeIf($this->input('period', 'month') !== 'custom'), 'required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
