<?php

namespace App\View\Presenters;

use App\Enums\ResidencyStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Mask;

/**
 * Top-bar search items as plain data for the JSON suggestions and the full results page. Only what an admin
 * needs to pick the right record: never a full phone number, email, address or any QR payload.
 */
class SearchResultsPresenter
{
    public function __construct(private readonly string $term) {}

    /** The JSON body of the suggestions endpoint. */
    public function suggestions(array $groups): array
    {
        $result = [];
        foreach ([['requests', 'Requests', 'document'], ['residents', 'Residents', 'users'], ['pages', 'Pages & actions', 'arrow']] as [$key, $label, $icon]) {
            $items = collect($groups[$key])->map(fn ($item) => match ($key) {
                'requests' => $this->request($item), 'residents' => $this->resident($item), default => $this->page($item),
            })->values()->all();
            $result[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'items' => $items];
        }
        $total = array_sum(array_map(fn ($group) => count($group['items']), $result));

        return ['term' => $this->term, 'total' => $total, 'groups' => $result, 'see_all_url' => route('admin.search.index', ['q' => $this->term])];
    }

    public function request(Reservation $reservation): array
    {
        $date = $reservation->created_at?->timezone('Asia/Manila')->format('M j, Y');

        return ['id' => 'request-'.$reservation->id, 'title' => '#'.$reservation->id.' · '.($reservation->service?->name ?? 'Unavailable service'),
            'meta' => implode(' · ', array_filter([$reservation->user?->name ?? 'Former account', $reservation->qrTicket?->ticket_code, $date])),
            'badge' => ['label' => $reservation->status->label(), 'tone' => 'status-'.$reservation->status->value],
            'url' => route('admin.reservations.show', $reservation)];
    }

    public function resident(User $resident): array
    {
        $contact = $resident->contact_number ? Mask::phone($resident->contact_number) : Mask::email($resident->email);
        $badge = ! $resident->is_active ? ['label' => 'Deactivated', 'tone' => 'tone-danger']
            : ['label' => $resident->residency_status?->label() ?? 'Residency not set',
                'tone' => $resident->residency_status === ResidencyStatus::Approved ? 'tone-ok' : 'tone-warn'];

        return ['id' => 'resident-'.$resident->id, 'title' => $resident->name,
            'meta' => implode(' · ', array_filter([$resident->sitio_name ?? 'No sitio yet', $contact])),
            'badge' => $badge, 'url' => route('admin.users.show', $resident)];
    }

    public function page(array $page): array
    {
        return ['id' => 'page-'.str_replace('.', '-', $page['route']), 'title' => $page['label'], 'meta' => 'Open page',
            'badge' => null, 'icon' => $page['icon'], 'url' => route($page['route'])];
    }
}
