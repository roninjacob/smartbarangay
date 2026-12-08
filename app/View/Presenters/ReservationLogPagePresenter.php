<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Http\Requests\Admin\ReservationReportRequest;
use App\Services\ReservationActivityTimeline;
use Illuminate\Support\Collection;

/**
 * The Activity log page in the shared Reports layout (06F): date presets (All time by default), the range in
 * words, removable chips for every applied filter and the filter options. It runs no queries; the admin list
 * comes from the controller.
 */
class ReservationLogPagePresenter
{
    private const PRESETS = ['all' => 'All time', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month',
        'last_month' => 'Last month', 'year' => 'This year'];

    public function __construct(
        private readonly array $filters,
        private readonly ?array $period,
        private readonly Collection $admins,
    ) {}

    public function url(array $changes = []): string
    {
        $query = array_filter([...$this->filters, ...$changes], fn ($value) => $value !== null && $value !== '' && $value !== 'all');
        if (($query['period'] ?? null) !== 'custom') {
            unset($query['start'], $query['end']);
        }

        return route('admin.reservation-logs.index', $query);
    }

    public function period(): string
    {
        return $this->filters['period'] ?? 'all';
    }

    public function presets(): array
    {
        return collect(self::PRESETS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label,
            'url' => $this->url(['period' => $key, 'page' => null]), 'current' => $this->period() === $key])->values()->all();
    }

    public function customOpen(): bool
    {
        return $this->period() === 'custom';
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

    /** Hidden fields that carry the other filters through a form that changes one of them. */
    public function hidden(array $except): array
    {
        return array_diff_key(array_filter($this->filters, fn ($value) => $value !== null && $value !== ''), array_flip([...$except, 'page']));
    }

    public function types(): array
    {
        return ReservationActivityTimeline::TYPES;
    }

    public function statuses(): array
    {
        return ReservationStatus::cases();
    }

    public function admins(): Collection
    {
        return $this->admins;
    }

    /** Every applied filter, each with a link that removes only that filter. */
    public function chips(): array
    {
        $chips = [];
        if ($this->period !== null) {
            $chips[] = ['label' => 'Date: '.($this->customOpen() ? $this->range() : ReservationReportRequest::MODES[$this->period()]), 'url' => $this->url(['period' => null, 'page' => null])];
        }
        if (filled($this->filters['type'] ?? null)) {
            $chips[] = ['label' => 'Activity: '.ReservationActivityTimeline::TYPES[$this->filters['type']], 'url' => $this->url(['type' => null, 'page' => null])];
        }
        if (filled($this->filters['status'] ?? null)) {
            $chips[] = ['label' => 'Changed to: '.ReservationStatus::from($this->filters['status'])->label(), 'url' => $this->url(['status' => null, 'page' => null])];
        }
        if (filled($this->filters['actor'] ?? null)) {
            $name = $this->admins->firstWhere('id', (int) $this->filters['actor'])?->name ?? 'Admin';
            $chips[] = ['label' => 'By: '.$name, 'url' => $this->url(['actor' => null, 'page' => null])];
        }
        if (filled($this->filters['search'] ?? null)) {
            $chips[] = ['label' => 'Search: '.$this->filters['search'], 'url' => $this->url(['search' => null, 'page' => null])];
        }

        return $chips;
    }
}
