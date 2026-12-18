<?php

namespace App\Http\Controllers;

use App\Enums\NotificationCategory;
use App\Enums\UserRole;
use App\Http\Requests\Resident\AcknowledgeNoticesRequest;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AccountNotifications;
use App\Services\MessageNotifications;
use App\Services\NotificationStore;
use App\Services\ReservationNotifications;
use App\Services\ScheduledNotifications;
use App\View\Composers\AttentionComposer;
use App\View\Presenters\NotificationFeedPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Notifications: listahan, pagbukas, mark as read at pop-up. */
class NotificationController extends Controller
{
    /** Notifications page na may filters. */
    public function index(Request $request): View
    {
        $filters = $request->validate(['filter' => ['nullable', 'in:all,unread'], 'category' => ['nullable', Rule::enum(NotificationCategory::class)]]);
        $filter = $filters['filter'] ?? 'all';
        $category = isset($filters['category']) ? NotificationCategory::from($filters['category']) : null;
        $user = $request->user();
        $notifications = $user->notificationHistory($filter === 'unread', $category)->paginate(15)->withQueryString();
        $feed = new NotificationFeedPresenter($user->role);

        return view('notifications.index', [
            'roleLabel' => $user->role === UserRole::Admin ? 'Admin' : 'Resident',
            'navigation' => config('navigation.'.$user->role->value), 'dashboardDate' => now('Asia/Manila'),
            'pageHeading' => 'Notifications', 'pageTitle' => 'Notifications', 'pageSection' => 'Your Account',
            'filter' => $filter, 'category' => $category, 'notifications' => $notifications, 'feed' => $feed,
            'groups' => $feed->groups($notifications->getCollection()),
            'chips' => $feed->chips($user->notificationCounts(), $filter, $category),
            'emptyState' => $feed->emptyState($filter, $category),
        ]);
    }

    /**
     * Summary para sa live update: unread count, 5 pinakabagong unread at bilang sa Messages menu. Walang ibang
     * personal na data.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = $user->notificationHistory(unreadOnly: true)->limit(5)->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'title' => (string) ($notification->data['title'] ?? 'Notification'),
                'message' => (string) ($notification->data['message'] ?? ''),
                'created_at' => $notification->created_at->toIso8601String(),
                // Hindi binabago ng message ang request, kaya hindi ito dapat magpalabas ng "reload" banner.
                'reservation_id' => ! in_array($notification->type, MessageNotifications::TYPES, true) && is_int($notification->data['reservation_id'] ?? null) ? $notification->data['reservation_id'] : null,
            ])->values();

        return response()->json(['unread' => $user->unreadNotifications()->count(), 'items' => $items,
            'messages' => ['count' => $user->waitingConversations(), 'label' => AttentionComposer::MESSAGES_LABEL[$user->role->value]]])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Minamarkahang nabasa at binubuksan ang page na tinutukoy ng notification. */
    public function open(Request $request, string $notification, NotificationStore $store): RedirectResponse
    {
        $owned = $this->owned($request, $notification);
        $owned->markAsRead();
        $store->acknowledge($request->user()->unacknowledgedNotices()->whereKey($owned->id));
        $data = $owned->data;
        $id = $data['reservation_id'] ?? null;
        $user = $request->user();
        if ($user->role === UserRole::Admin && $owned->type === ScheduledNotifications::ADMIN_DAILY_SUMMARY) {
            return to_route('admin.home');
        }
        // Ang account notifications ay bumubukas sa profile ng resident (resident) o sa account page ng resident
        // (admin).
        if ($user->role === UserRole::Resident && in_array($owned->type, AccountNotifications::RESIDENT_TYPES, true)) {
            return to_route('resident.profile.edit');
        }
        if ($user->role === UserRole::Admin && in_array($owned->type, AccountNotifications::ADMIN_TYPES, true)) {
            $resident = $data['resident_user_id'] ?? null;
            if (is_int($resident) && User::residents()->whereKey($resident)->exists()) {
                return to_route('admin.users.show', $resident);
            }

            return to_route('admin.users.index');
        }
        $message = in_array($owned->type, MessageNotifications::TYPES, true);
        if ($message && $id === null) {
            return redirect()->to(($user->role === UserRole::Resident ? route('resident.profile.edit') : route('admin.users.show', (int) ($data['resident_user_id'] ?? 0))).'#messages');
        }
        if (($message || in_array($owned->type, ReservationNotifications::typesFor($user), true)) && is_int($id) && $id > 0) {
            $target = Reservation::whereKey($id)
                ->when($user->role === UserRole::Resident, fn ($query) => $query->where('user_id', $user->id))->first(['id']);
            if ($target) {
                return redirect()->to(route($user->role->value.'.reservations.show', $target).($message ? '#messages' : ''));
            }
        }

        return to_route($user->role->value.'.notifications.index')->with('status', 'This request is no longer available. Your notification has been kept in history.');
    }

    /** "Got it" sa one-time pop-up: hindi na lalabas ulit ang notices. Nasa history pa rin, pati ang unread. */
    public function acknowledge(AcknowledgeNoticesRequest $request, NotificationStore $store): JsonResponse|RedirectResponse
    {
        $store->acknowledge($request->user()->unacknowledgedNotices()->whereKey($request->validated('ids')));

        return $request->expectsJson() ? response()->json(['ok' => true]) : to_route('resident.home');
    }

    /** Minamarkahang nabasa ang isang notification. */
    public function read(Request $request, string $notification, NotificationStore $store): RedirectResponse
    {
        $this->owned($request, $notification)->markAsRead();
        $store->acknowledge($request->user()->unacknowledgedNotices()->whereKey($notification));

        return to_route($request->user()->role->value.'.notifications.index')->with('status', 'Notification marked as read.');
    }

    /** Minamarkahang nabasa lahat. */
    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return to_route($request->user()->role->value.'.notifications.index')->with('status', 'All your notifications are marked as read.');
    }

    private function owned(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }
}
