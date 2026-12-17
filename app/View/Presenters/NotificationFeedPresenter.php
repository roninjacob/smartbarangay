<?php

namespace App\View\Presenters;

use App\Enums\NotificationCategory;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Services\AccountNotifications;
use App\Services\MessageNotifications;
use App\Services\PickupPlans;
use App\Services\ScheduledNotifications;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Display data for the bell menu and the notifications page: one row per notification (category icon, title,
 * message, relative time, unread state, open and mark-read actions), the day groups and the filter chips.
 * Runs no queries: it gets the notifications and the counts from the controller or the bell composer.
 */
class NotificationFeedPresenter
{
    public const MENU_LIMIT = 5;

    private readonly string $routes;

    public function __construct(private readonly UserRole $role)
    {
        $this->routes = $role->value.'.notifications.';
    }

    /**
     * @return array{id: string, title: string, message: string, category: ?NotificationCategory, icon: string,
     *     unread: bool, time: CarbonInterface, when: string, exact: string, openLabel: string, officeMessage: ?string, fields: list<string>, bookAgain: list<array{label: string, url: string}>, askComing: ?string, openUrl: string, readUrl: string}
     */
    public function item(DatabaseNotification $notification): array
    {
        $data = $notification->data;
        $category = NotificationCategory::forType($notification->type);
        $time = $notification->created_at->copy()->timezone('Asia/Manila');

        return [
            'id' => $notification->id,
            'title' => (string) ($data['title'] ?? 'Notification'),
            'message' => (string) ($data['message'] ?? 'Open this notification to review your request.'),
            'category' => $category,
            'icon' => $category?->icon() ?? 'status',
            'unread' => $notification->read_at === null,
            'time' => $time,
            'when' => $this->when($time),
            'exact' => $time->format('M j, Y · g:i A').' PHT',
            'openLabel' => $this->openLabel($notification->type, $data['decision'] ?? null),
            'officeMessage' => filled($data['office_message'] ?? null) ? (string) $data['office_message'] : null,
            'fields' => is_array($data['fields'] ?? null) ? $data['fields'] : [],
            'bookAgain' => $this->bookAgain($data['book_again'] ?? []),
            'askComing' => $this->askComing($notification, $data),
            'openUrl' => route($this->routes.'open', $notification->id),
            'readUrl' => route($this->routes.'read', $notification->id),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function items(iterable $notifications): array
    {
        return collect($notifications)->map(fn (DatabaseNotification $notification) => $this->item($notification))->values()->all();
    }

    /**
     * The page's notifications grouped by day in Philippine time: Today, Yesterday, Earlier.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function groups(iterable $notifications): array
    {
        $today = now('Asia/Manila')->startOfDay();

        return collect($this->items($notifications))->groupBy(fn (array $item) => match (true) {
            $item['time']->greaterThanOrEqualTo($today) => 'Today',
            $item['time']->greaterThanOrEqualTo($today->copy()->subDay()) => 'Yesterday',
            default => 'Earlier',
        })->map(fn (Collection $items) => $items->all())->all();
    }

    /**
     * Read-state chips (All, Unread) and category chips, each with its count and a link that keeps the other filter.
     *
     * @param  array{all: int, unread: int, categories: array<string, array{all: int, unread: int}>}  $counts
     * @return array{read: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    public function chips(array $counts, string $filter, ?NotificationCategory $category): array
    {
        $key = $filter === 'unread' ? 'unread' : 'all';
        $read = [];
        foreach (['all' => 'All', 'unread' => 'Unread'] as $value => $label) {
            $read[] = ['label' => $label, 'count' => $counts[$value], 'current' => $filter === $value, 'dot' => $value === 'unread',
                'url' => $this->url($value, $category)];
        }
        $categories = [['label' => 'All categories', 'icon' => null, 'count' => $counts[$key], 'current' => $category === null, 'key' => 'all',
            'url' => $this->url($filter, null)]];
        foreach (NotificationCategory::cases() as $option) {
            $categories[] = ['label' => $option->label(), 'icon' => $option->icon(), 'count' => $counts['categories'][$option->value][$key],
                'current' => $category === $option, 'key' => $option->value, 'url' => $this->url($filter, $option)];
        }

        return ['read' => $read, 'categories' => $categories];
    }

    /** @return array{title: string, text: string} */
    public function emptyState(string $filter, ?NotificationCategory $category): array
    {
        return [
            'title' => $filter === 'unread' ? "You're all caught up." : 'No notifications yet.',
            'text' => $category ? 'Nothing in '.$category->label().' yet. Choose All categories to see every update.'
                : ($filter === 'unread' ? 'You have no unread notifications. Your read updates remain in All.' : 'New request updates will appear here.'),
        ];
    }

    public function indexUrl(): string
    {
        return route($this->routes.'index');
    }

    public function readAllUrl(): string
    {
        return route($this->routes.'read-all');
    }

    public function headline(): string
    {
        return $this->role === UserRole::Admin ? 'What needs your attention' : 'What is new for you';
    }

    public function subtitle(): string
    {
        return $this->role === UserRole::Admin
            ? 'Updates about Residents’ requests and accounts. Read notifications stay in your history.'
            : 'Updates about your requests and your account. Read notifications stay in your history.';
    }

    /** "Just now", "5 min ago", "3 h ago", "Yesterday", the weekday within a week, then the date. */
    private function when(CarbonInterface $time): string
    {
        $now = now('Asia/Manila');
        $minutes = (int) floor($time->diffInMinutes($now, true));

        return match (true) {
            $minutes < 1 => 'Just now',
            $minutes < 60 => $minutes.' min ago',
            $time->isSameDay($now) => (int) floor($minutes / 60).' h ago',
            $time->isSameDay($now->copy()->subDay()) => 'Yesterday',
            $time->greaterThan($now->copy()->subDays(7)) => $time->format('l'),
            $time->isSameYear($now) => $time->format('M j'),
            default => $time->format('M j, Y'),
        };
    }

    /** Where "I'll be there" and "I can't make it" are sent, while the question is open and can still be answered. */
    private function askComing(DatabaseNotification $notification, array $data): ?string
    {
        return is_string($data['ask_until'] ?? null) && $notification->getAttribute('acknowledged_at') === null && CarbonImmutable::parse($data['ask_until'])->isFuture()
            ? route('resident.reservations.pickup.answer', (int) $data['reservation_id']) : null;
    }

    /** One button per request the office cancelled with a closed day. */
    private function bookAgain(array $requests): array
    {
        return array_map(fn (array $request) => ['label' => count($requests) === 1 ? 'Book again' : 'Book '.$request['service'].' again',
            'url' => route('resident.reservations.book-again', (int) $request['id'])], $requests);
    }

    private function openLabel(string $type, ?string $decision): string
    {
        if (in_array($type, MessageNotifications::TYPES, true)) {
            return 'Read message';
        }
        if ($type === PickupPlans::DAY_CLOSED_TYPE) {
            return 'Choose another day';
        }
        if ($decision === ResidencyStatus::NeedsCorrection->value) {
            return 'Correct my profile';
        }
        if ($type === ScheduledNotifications::ADMIN_DAILY_SUMMARY) {
            return 'Open dashboard';
        }
        if (in_array($type, [...AccountNotifications::RESIDENT_TYPES, ...AccountNotifications::ADMIN_TYPES], true)) {
            return $this->role === UserRole::Admin ? 'Open account' : 'Open profile';
        }

        return 'Open request';
    }

    private function url(string $filter, ?NotificationCategory $category): string
    {
        return route($this->routes.'index', array_filter(['filter' => $filter === 'unread' ? 'unread' : null, 'category' => $category?->value]));
    }
}
