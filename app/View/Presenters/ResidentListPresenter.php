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

    /**
     * The four numbers above the list; each one opens the list it counts.
     *
     * @param  User  $overview  the totals of User::residentOverview()
     * @return list<array{label: string, value: int, icon: string, tone: string, note: string, href: string}>
     */
    public function stats(User $overview): array
    {
        $list = fn (array $filter = []) => route('admin.users.index', $filter);

        return [
            ['label' => 'All residents', 'value' => (int) $overview->total, 'icon' => 'users', 'tone' => 'approved', 'note' => 'Registered accounts', 'href' => $list()],
            ['label' => 'For review', 'value' => (int) $overview->awaiting_review, 'icon' => 'clock', 'tone' => 'pending', 'note' => 'Waiting for residency approval', 'href' => $list(['review' => 'waiting'])],
            ['label' => 'Approved', 'value' => (int) $overview->approved, 'icon' => 'check-circle', 'tone' => 'completed', 'note' => 'Can request documents', 'href' => $list(['residency' => ResidencyStatus::Approved->value])],
            ['label' => 'Email not verified', 'value' => (int) $overview->unverified, 'icon' => 'alert', 'tone' => 'rejected', 'note' => 'Still to confirm their email', 'href' => $list(['verification' => 'unverified'])],
        ];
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
