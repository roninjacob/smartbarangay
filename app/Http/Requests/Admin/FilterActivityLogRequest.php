<?php

namespace App\Http\Requests\Admin;

use App\Enums\ActivityCategory;
use App\Enums\UserRole;
use App\Support\SearchTerm;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters ng Activity log, lahat nasa query string. Kapag walang period, lahat ng oras. Gamit ng page at ng CSV. */
class FilterActivityLogRequest extends FormRequest
{
    protected $redirectRoute = 'admin.activity-log.index';

    public const PERIODS = ['today' => 'Today', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days', 'month' => 'This month', 'custom' => 'Custom'];

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('search')) {
            $this->merge(['search' => SearchTerm::clean($this->input('search'))]);
        }
    }

    public function rules(): array
    {
        $custom = $this->input('period') !== 'custom';

        return [
            'period' => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'start' => [Rule::excludeIf($custom), 'required', 'date_format:Y-m-d'],
            'end' => [Rule::excludeIf($custom), 'required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'category' => ['nullable', Rule::enum(ActivityCategory::class)],
            'actor' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'resident' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'search' => ['nullable', 'string', 'max:'.SearchTerm::MAX_LENGTH],
        ];
    }

    public function filters(): array
    {
        return array_filter($this->safe()->only(['period', 'start', 'end', 'category', 'actor', 'resident', 'search']),
            fn ($value) => $value !== null && $value !== '');
    }

    /** Mga araw sa Manila bilang UTC bounds (hindi kasama ang dulo), o null para sa lahat. */
    public function period(): ?array
    {
        $filters = $this->filters();
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        $range = match ($filters['period'] ?? null) {
            'today' => [$today, $today],
            'last_7' => [$today->subDays(6), $today],
            'last_30' => [$today->subDays(29), $today],
            'month' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'custom' => [CarbonImmutable::createFromFormat('!Y-m-d', $filters['start'], 'Asia/Manila'),
                CarbonImmutable::createFromFormat('!Y-m-d', $filters['end'], 'Asia/Manila')],
            default => null,
        };
        if ($range === null) {
            return null;
        }

        return ['start' => $range[0], 'end' => $range[1], 'from' => $range[0]->utc()->format('Y-m-d H:i:s'),
            'until' => $range[1]->addDay()->utc()->format('Y-m-d H:i:s')];
    }
}
