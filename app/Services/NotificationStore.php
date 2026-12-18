<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * Ito lang ang nagsusulat sa notifications table. Dahil unique ang recipient/event key, hindi nadodoble ang event:
 * kapag naulit, naiiwan ang orihinal na text at read state. Ang "Important" notifications ay lumalabas din bilang
 * pop-up sa susunod na page ng resident hanggang i-acknowledge niya.
 */
class NotificationStore
{
    /** True kapag may bagong na-save; false kapag mayroon na nito ang tatanggap. */
    public function put(User $recipient, string $key, string $type, string $category, string $title, string $message, array $context = [], bool $important = false): bool
    {
        return $recipient->notifications()->firstOrCreate(['event_key' => $key], [
            'id' => (string) Str::uuid(), 'type' => $type, 'important' => $important,
            'data' => [...$context, 'category' => $category, 'title' => $title, 'message' => $message],
            'read_at' => null,
        ])->wasRecentlyCreated;
    }

    /** Pinapalitan ng mas bagong event ang mga important notice na ito, para hindi lumabas bilang pop-up ang luma. */
    public function supersede(User $recipient, array $types, string $newKey = '', ?int $reservationId = null): void
    {
        $this->acknowledge($recipient->unacknowledgedNotices()->whereIn('type', $types)->where('event_key', '!=', $newKey)
            ->when($reservationId, fn ($query) => $query->where('data->reservation_id', $reservationId)));
    }

    /** "Got it": nakita na ng resident ang mga important notice. Nasa history pa rin. */
    public function acknowledge(Builder|Relation $notices): void
    {
        $notices->update(['acknowledged_at' => now()]);
    }

    /** Pinapatakbo ang callback para sa bawat active at verified na admin, naka-chunk. */
    public function eachAdmin(Closure $callback): void
    {
        User::notifiableAdmins()->chunkById(100, function ($admins) use ($callback): void {
            foreach ($admins as $admin) {
                $callback($admin);
            }
        });
    }
}
