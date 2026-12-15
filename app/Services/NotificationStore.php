<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * The only writer of the notifications table. The unique recipient/event key makes every event idempotent: a
 * replay keeps the original text and read state. "Important" notifications also open once as a pop-up on the
 * resident's next page, until the resident acknowledges them (User::unacknowledgedNotices).
 */
class NotificationStore
{
    /** True when a new notification was stored; false when this recipient already has this event. */
    public function put(User $recipient, string $key, string $type, string $category, string $title, string $message, array $context = [], bool $important = false): bool
    {
        return $recipient->notifications()->firstOrCreate(['event_key' => $key], [
            'id' => (string) Str::uuid(), 'type' => $type, 'important' => $important,
            'data' => [...$context, 'category' => $category, 'title' => $title, 'message' => $message],
            'read_at' => null,
        ])->wasRecentlyCreated;
    }

    /** A newer event replaces these important notices, so an outdated one never opens as a pop-up. */
    public function supersede(User $recipient, array $types, string $newKey = '', ?int $reservationId = null): void
    {
        $this->acknowledge($recipient->unacknowledgedNotices()->whereIn('type', $types)->where('event_key', '!=', $newKey)
            ->when($reservationId, fn ($query) => $query->where('data->reservation_id', $reservationId)));
    }

    /** "Got it": the resident has seen these important notices. They stay in the notification history. */
    public function acknowledge(Builder|Relation $notices): void
    {
        $notices->update(['acknowledged_at' => now()]);
    }

    /** Runs the callback for every active, verified admin, in chunks. */
    public function eachAdmin(Closure $callback): void
    {
        User::notifiableAdmins()->chunkById(100, function ($admins) use ($callback): void {
            foreach ($admins as $admin) {
                $callback($admin);
            }
        });
    }
}
