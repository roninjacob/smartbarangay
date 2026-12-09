<?php

namespace App\View\Presenters;

use App\Enums\ActivityCategory;
use App\Http\Requests\Admin\FilterActivityLogRequest;
use Illuminate\Support\Collection;

/**
 * Activity log filters: date presets (All time by default), category, admin, resident and search, the range in
 * words, removable chips and the sign-in problems summary. Every filter lives in the query string. No queries.
 */
class ActivityLogPagePresenter
{
    public function __construct(
        private readonly array $filters,
        private readonly ?array $period,
        private readonly Collection $admins,
        private readonly array $signInProblems,
        private readonly ?string $residentName = null,
    ) {}

    public function url(array $changes = [], string $route = 'admin.activity-log.index'): string
    {
        $query = array_filter([...$this->filters, ...$changes], fn ($value) => $value !== null && $value !== '');
        if (($query['period'] ?? null) !== 'custom') {
            unset($query['start'], $query['end']);
        }
        unset($query['page']);

        return route($route, $query);
    }

    public function csvUrl(): string
    {
        return $this->url([], 'admin.activity-log.export');
    }

    public function filters(): array
    {
        return $this->filters;
    }

    public function presets(): array
    {
        $current = $this->filters['period'] ?? 'all';
        $presets = ['all' => 'All time', ...array_diff_key(FilterActivityLogRequest::PERIODS, ['custom' => true])];

        return collect($presets)->map(fn ($label, $key) => ['key' => $key, 'label' => $label,
            'url' => $this->url(['period' => $key === 'all' ? null : $key]), 'current' => $current === $key])->values()->all();
    }

    public function customOpen(): bool
    {
        return ($this->filters['period'] ?? null) === 'custom';
    }

    public function customStart(): string
    {
        return $this->filters['start'] ?? ($this->period['start'] ?? now('Asia/Manila'))->format('Y-m-d');
    }

    public function customEnd(): string
    {
        return $this->filters['end'] ?? ($this->period['end'] ?? now('Asia/Manila'))->format('Y-m-d');
    }

    public function range(): string
    {
        return $this->period === null ? 'All time' : ReportPagePresenter::words($this->period['start'], $this->period['end']);
    }

    /** Hidden fields that carry the other filters through a form that changes some of them. */
    public function hidden(array $except): array
    {
        return array_diff_key($this->filters, array_flip($except));
    }

    /** @return list<ActivityCategory> */
    public function categories(): array
    {
        return ActivityCategory::cases();
    }

    public function admins(): Collection
    {
        return $this->admins;
    }

    public function residentUrl(int $residentId): string
    {
        return $this->url(['resident' => $residentId]);
    }

    public function signInProblems(): array
    {
        $total = $this->signInProblems['failed'] + $this->signInProblems['throttled'];

        return [...$this->signInProblems, 'total' => $total, 'alert' => $total > 0,
            'url' => $this->url(['category' => ActivityCategory::Security->value, 'search' => null])];
    }

    /** Every applied filter, each with a link that removes only that filter. */
    public function chips(): array
    {
        $chips = [];
        if (isset($this->filters['period'])) {
            $chips[] = ['label' => 'Date: '.($this->customOpen() ? $this->range() : FilterActivityLogRequest::PERIODS[$this->filters['period']]), 'url' => $this->url(['period' => null])];
        }
        if (isset($this->filters['category'])) {
            $chips[] = ['label' => 'Category: '.ActivityCategory::from($this->filters['category'])->label(), 'url' => $this->url(['category' => null])];
        }
        if (isset($this->filters['actor'])) {
            $name = $this->admins->firstWhere('id', (int) $this->filters['actor'])?->name ?? 'Account #'.$this->filters['actor'];
            $chips[] = ['label' => 'By: '.$name, 'url' => $this->url(['actor' => null])];
        }
        if (isset($this->filters['resident'])) {
            $chips[] = ['label' => 'Resident: '.($this->residentName ?? 'Account #'.$this->filters['resident']), 'url' => $this->url(['resident' => null])];
        }
        if (isset($this->filters['search'])) {
            $chips[] = ['label' => 'Search: '.$this->filters['search'], 'url' => $this->url(['search' => null])];
        }

        return $chips;
    }
}
