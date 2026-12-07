<?php

namespace App\View\Presenters;

use App\Enums\ResidencyStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Residents list filters: the search stays in view, the other five filters sit in a collapsible panel. Each
 * active filter becomes a chip whose link is the same list without that filter.
 */
class ResidentListPresenter
{
    /** Filters inside the collapsible panel, in display order. */
    public const PANEL_FILTERS = ['status', 'verification', 'residency', 'review', 'sitio'];

    public function __construct(private readonly array $filters, private readonly Collection $sitios) {}

    /** @return list<array{key: string, label: string, removeUrl: string}> */
    public function activeFilters(): array
    {
        $chips = [];
        foreach (self::PANEL_FILTERS as $key) {
            $value = (string) ($this->filters[$key] ?? '');
            if ($value === '') {
                continue;
            }
            $chips[] = ['key' => $key, 'label' => $this->label($key, $value),
                'removeUrl' => route('admin.users.index', array_diff_key($this->filters, [$key => true]))];
        }

        return $chips;
    }

    public function activeCount(): int
    {
        return count($this->activeFilters());
    }

    private function label(string $key, string $value): string
    {
        return match ($key) {
            'status' => 'Account: '.($value === 'active' ? 'Active' : 'Inactive'),
            'verification' => 'Email: '.($value === 'verified' ? 'Verified' : 'Not verified'),
            'residency' => ResidencyStatus::from($value)->label(),
            'review' => User::REVIEW_QUEUES[$value],
            'sitio' => 'Sitio: '.($value === 'none' ? 'Not set' : ($this->sitios->firstWhere('id', (int) $value)?->name ?? 'Unknown')),
        };
    }
}
