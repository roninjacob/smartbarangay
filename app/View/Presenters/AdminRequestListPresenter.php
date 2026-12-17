<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;

/** Display data for the Admin request list (status tabs and empty state). It runs no queries. */
final class AdminRequestListPresenter
{
    /**
     * @param  array<string, mixed>  $filters  validated list filters
     * @param  array<string, int>  $counts  requests per status for the filters other than status
     */
    public function __construct(private readonly array $filters, private readonly array $counts) {}

    /** "All" plus one tab per status; each keeps the other filters and starts at page 1. */
    public function statusTabs(): array
    {
        $current = $this->filters['status'] ?? null;
        $others = array_filter(array_diff_key($this->filters, ['status' => true]), fn ($value) => $value !== null && $value !== '');
        $tabs = [['label' => 'All', 'count' => array_sum($this->counts), 'href' => route('admin.reservations.index', $others),
            'current' => $current === null, 'tone' => 'all']];
        foreach (ReservationStatus::cases() as $status) {
            $tabs[] = ['label' => $status->label(), 'count' => $this->counts[$status->value] ?? 0,
                'href' => route('admin.reservations.index', [...$others, 'status' => $status->value]),
                'current' => $current === $status->value, 'tone' => $status->value];
        }

        return $tabs;
    }

    /**
     * The non-empty statuses of the current list, for the coloured bar under the tabs.
     *
     * @return list<array{tone: string, count: int}>
     */
    public function spread(): array
    {
        return array_values(array_filter(array_map(fn (ReservationStatus $status) => ['tone' => $status->value, 'count' => $this->counts[$status->value] ?? 0],
            ReservationStatus::cases()), fn (array $part) => $part['count'] > 0));
    }

    public function reviewUrl(): string
    {
        return route('admin.reservations.index', ['followup' => 'awaiting_review']);
    }

    public function readyUrl(): string
    {
        return route('admin.reservations.index', ['status' => ReservationStatus::ReadyForPickup->value]);
    }

    public function currentStatus(): ?string
    {
        return $this->filters['status'] ?? null;
    }

    public function hasFilters(): bool
    {
        return collect($this->filters)->contains(fn ($value) => $value !== null && $value !== '');
    }

    public function emptyTitle(): string
    {
        return $this->hasFilters() || array_sum($this->counts) > 0 ? 'No matching reservations on this page' : 'No reservations yet';
    }
}
