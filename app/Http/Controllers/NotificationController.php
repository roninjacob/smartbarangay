<?php

namespace App\Http\Controllers;

use App\Enums\NotificationCategory;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;
use App\Services\AccountNotifications;
use App\Services\ReservationNotifications;
use App\Services\ScheduledNotifications;
use App\View\Presenters\NotificationFeedPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NotificationController extends Controller
{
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

    /** Live-update summary: unread count and the 5 newest unread items. No other personal data. */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = $user->notificationHistory(unreadOnly: true)->limit(5)->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'title' => (string) ($notification->data['title'] ?? 'Notification'),
                'message' => (string) ($notification->data['message'] ?? ''),
                'created_at' => $notification->created_at->toIso8601String(),
                'reservation_id' => is_int($notification->data['reservation_id'] ?? null) ? $notification->data['reservation_id'] : null,
            ])->values();

        return response()->json(['unread' => $user->unreadNotifications()->count(), 'items' => $items])
            ->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $owned = $this->owned($request, $notification);
        $owned->markAsRead();
        $data = $owned->data;
        $id = $data['reservation_id'] ?? null;
        $user = $request->user();
        if ($user->role === UserRole::Admin && $owned->type === ScheduledNotifications::ADMIN_DAILY_SUMMARY) {
            return to_route('admin.home');
        }
        // Account notifications open the resident's profile (resident) or the resident's account page (admin).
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
        if (in_array($owned->type, ReservationNotifications::typesFor($user), true) && is_int($id) && $id > 0) {
            $target = Reservation::whereKey($id)
                ->when($user->role === UserRole::Resident, fn ($query) => $query->where('user_id', $user->id))->first(['id']);
            if ($target) {
                return to_route($user->role->value.'.reservations.show', $target);
            }
        }

        return to_route($user->role->value.'.notifications.index')->with('status', 'This request is no longer available. Your notification has been kept in history.');
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $this->owned($request, $notification)->markAsRead();

        return to_route($request->user()->role->value.'.notifications.index')->with('status', 'Notification marked as read.');
    }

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
