<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Admin top-bar search: requests, residents, and pages or actions. Each group selects only the columns it shows
 * and eager-loads its names, so a suggestion list costs three small queries. Nothing is recorded.
 */
class GlobalSearch
{
    public const SUGGESTION_LIMIT = 5;

    public const MIN_LENGTH = 2;

    /** Pages and actions an admin can open, with the words that find them. */
    private const PAGES = [
        ['label' => 'Dashboard', 'route' => 'admin.home', 'icon' => 'dashboard', 'words' => 'home overview today'],
        ['label' => 'Requests', 'route' => 'admin.reservations.index', 'icon' => 'document', 'words' => 'reservations list queue'],
        ['label' => 'Schedules', 'route' => 'admin.schedules.calendar', 'icon' => 'calendar', 'words' => 'calendar office hours closed dates sessions'],
        ['label' => 'Residents', 'route' => 'admin.users.index', 'icon' => 'users', 'words' => 'accounts residency review people'],
        ['label' => 'Services & documents', 'route' => 'admin.services.index', 'icon' => 'services', 'words' => 'settings certificates fees requirements'],
        ['label' => 'New service', 'route' => 'admin.services.create', 'icon' => 'plus', 'words' => 'add create service settings'],
        ['label' => 'Sitios', 'route' => 'admin.sitios.index', 'icon' => 'pin', 'words' => 'settings puroks address areas'],
        ['label' => 'Settings', 'route' => 'admin.settings.edit', 'icon' => 'services', 'words' => 'preferences barangay officials captain theme'],
        ['label' => 'Reservation report', 'route' => 'admin.reports.reservations', 'icon' => 'chart', 'words' => 'reports analytics requests'],
        ['label' => 'Collections report', 'route' => 'admin.reports.collections', 'icon' => 'cash', 'words' => 'reports payments fees money'],
        ['label' => 'Recorded check-ins', 'route' => 'admin.reports.checkins', 'icon' => 'chart', 'words' => 'reports arrivals pickup'],
        ['label' => 'Finalized PDFs', 'route' => 'admin.reports.documents', 'icon' => 'chart', 'words' => 'reports certificates documents'],
        ['label' => 'Activity log', 'route' => 'admin.activity-log.index', 'icon' => 'history', 'words' => 'audit history sign-in security events'],
        ['label' => 'QR Verification', 'route' => 'admin.qr-verification.index', 'icon' => 'qr', 'words' => 'scan ticket verify pickup'],
        ['label' => 'IoT Dashboard', 'route' => 'admin.iot-dashboard.index', 'icon' => 'chip', 'words' => 'scanner device camera'],
        ['label' => 'Notifications', 'route' => 'admin.notifications.index', 'icon' => 'bell', 'words' => 'alerts messages'],
        ['label' => 'My profile', 'route' => 'admin.profile.edit', 'icon' => 'account', 'words' => 'account password picture'],
    ];

    /** The three groups for live suggestions, at most five items each. */
    public function suggestions(string $term): array
    {
        return [
            'requests' => $this->requests($term)->limit(self::SUGGESTION_LIMIT)->get(),
            'residents' => $this->residents($term)->limit(self::SUGGESTION_LIMIT)->get(),
            'pages' => array_slice($this->pages($term), 0, self::SUGGESTION_LIMIT),
        ];
    }

    /** The full results page: requests and residents paginated separately, every matching page. */
    public function results(string $term, int $perPage = 10): array
    {
        return [
            'requests' => $this->requests($term)->paginate($perPage, ['*'], 'requests_page')->withQueryString(),
            'residents' => $this->residents($term)->paginate($perPage, ['*'], 'residents_page')->withQueryString(),
            'pages' => $this->pages($term),
        ];
    }

    public function requests(string $term): Builder
    {
        return Reservation::query()->matchingSearch($term)
            ->select(['reservations.id', 'reservations.user_id', 'reservations.service_id', 'reservations.status', 'reservations.created_at', 'reservations.resident_snapshot'])
            ->with(['user:id,name', 'service:id,name', 'qrTicket:id,reservation_id,ticket_code'])
            ->newestFirst();
    }

    public function residents(string $term): Builder
    {
        return User::query()->residents()->matchingSearch($term)
            ->select(['users.id', 'users.name', 'users.email', 'users.contact_number', 'users.is_active', 'users.residency_status', 'users.created_at'])
            ->withSitioName()->orderBy('users.name')->orderBy('users.id');
    }

    /** Pages whose name or keywords contain every typed word. */
    public function pages(string $term): array
    {
        $words = array_filter(explode(' ', mb_strtolower($term)));

        return array_values(array_filter(self::PAGES, function (array $page) use ($words) {
            $haystack = mb_strtolower($page['label'].' '.$page['words']);
            foreach ($words as $word) {
                if (! str_contains($haystack, $word)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** A few pages to offer when the box is empty. */
    public function quickLinks(): Collection
    {
        return collect(self::PAGES)->whereIn('route', ['admin.reservations.index', 'admin.users.index', 'admin.schedules.calendar', 'admin.activity-log.index'])->values();
    }
}
