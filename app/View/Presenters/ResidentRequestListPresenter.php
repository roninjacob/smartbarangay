<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * My Requests (06D): filter chips with counts, then the current page split into active and past requests.
 * Built from the page and the per-status counts the controller loaded; no queries.
 */
final class ResidentRequestListPresenter
{
    private const CHIPS = ['all' => 'All', 'active' => 'Active', 'completed' => 'Completed', 'closed' => 'Cancelled or rejected'];

    /** @param  array<string, int>  $counts  per status value */
    public function __construct(
        private readonly LengthAwarePaginator $requests,
        private readonly array $counts,
        private readonly string $view,
        private readonly string $search,
    ) {}

    /** @return list<array{key: string, label: string, count: int, url: string, current: bool}> */
    public function chips(): array
    {
        $count = fn (ReservationStatus ...$statuses) => array_sum(array_map(fn ($status) => $this->counts[$status->value] ?? 0, $statuses));
        $totals = [
            'all' => array_sum($this->counts),
            'active' => $count(...ReservationStatus::occupyingStatuses()),
            'completed' => $count(ReservationStatus::Completed),
            'closed' => $count(ReservationStatus::Rejected, ReservationStatus::Cancelled),
        ];

        return array_map(fn ($key) => [
            'key' => $key, 'label' => self::CHIPS[$key], 'count' => $totals[$key],
            'url' => route('resident.reservations.index', array_filter(['view' => $key === 'all' ? null : $key, 'search' => $this->search ?: null])),
            'current' => $key === ($this->view === '' ? 'all' : $this->view),
        ], array_keys(self::CHIPS));
    }

    public function hasAny(): bool
    {
        return array_sum($this->counts) > 0;
    }

    public function isFiltered(): bool
    {
        return ! in_array($this->view, ['', 'all'], true) || $this->search !== '';
    }

    public function search(): string
    {
        return $this->search;
    }

    public function view(): string
    {
        return $this->view;
    }

    /** The page's requests grouped as the list shows them: active ones first, then past ones. */
    public function sections(): array
    {
        $active = ReservationStatus::occupyingStatuses();
        $groups = collect($this->requests->items())->partition(fn (Reservation $reservation) => in_array($reservation->status, $active, true));

        return array_values(array_filter([
            ['id' => 'active-requests', 'title' => 'Active requests', 'cards' => $groups[0]->map(fn ($reservation) => $this->card($reservation))->all()],
            ['id' => 'past-requests', 'title' => 'Past requests', 'cards' => $groups[1]->map(fn ($reservation) => $this->card($reservation))->all()],
        ], fn ($section) => $section['cards'] !== []));
    }

    public function card(Reservation $reservation): array
    {
        $date = $reservation->appointment->date;

        return [
            'id' => $reservation->id,
            'service' => $reservation->service->name,
            'status' => $reservation->status,
            'date' => $date,
            'session' => ResidentRequestCopy::session($reservation->appointment),
            'next' => ResidentRequestCopy::nextStep($reservation->status),
            'progress' => ResidentRequestCopy::progress($reservation->status),
            'unread' => (int) ($reservation->messageThread?->unread_count ?? 0),
            'submitted' => $reservation->created_at,
            'url' => route('resident.reservations.show', $reservation),
        ];
    }

    public function flowLength(): int
    {
        return count(ResidentRequestCopy::FLOW);
    }
}
