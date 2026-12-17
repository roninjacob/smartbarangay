<?php

namespace App\Services;

use App\Models\Message;
use App\Models\MessageThread;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/** In-app notifications about messages: one per message and recipient, read together with their conversation. */
class MessageNotifications
{
    public const RESIDENT_OFFICE_MESSAGE = 'resident.office_message';

    public const ADMIN_RESIDENT_MESSAGE = 'admin.resident_message';

    public const TYPES = [self::RESIDENT_OFFICE_MESSAGE, self::ADMIN_RESIDENT_MESSAGE];

    /** Characters of the message shown in the notification. */
    private const EXCERPT = 140;

    public function __construct(private readonly NotificationStore $store) {}

    public function sent(MessageThread $thread, Message $message): void
    {
        $about = $thread->reservation ? $thread->reservation->service->name.' request #'.$thread->reservation_id : 'residency';
        $excerpt = Str::limit(Str::squish($message->body), self::EXCERPT);
        $context = ['message_thread_id' => $thread->id, 'resident_user_id' => $thread->user_id,
            ...($thread->reservation_id ? ['reservation_id' => $thread->reservation_id] : [])];
        $key = $this->prefix($thread).$message->id;
        if ($message->from_office) {
            $this->store->put($thread->resident, $key, self::RESIDENT_OFFICE_MESSAGE, 'action_required', 'New Message from the Office',
                'About your '.$about.': '.$excerpt, $context, important: true);

            return;
        }
        $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, $key, self::ADMIN_RESIDENT_MESSAGE, 'action_required',
            'New Message from a Resident', $thread->resident->name.', '.$about.': '.$excerpt, $context));
    }

    /** Opening a conversation also clears its notifications: for the resident, or for every admin (the office is one side). */
    public function clear(MessageThread $thread, bool $office): void
    {
        $notifications = DatabaseNotification::where('notifiable_type', $thread->resident->getMorphClass())
            ->whereIn('notifiable_id', $office ? User::admins()->reorder()->select('id') : [$thread->user_id])
            ->where('event_key', 'like', $this->prefix($thread).'%');
        (clone $notifications)->whereNull('read_at')->update(['read_at' => now()]);
        $notifications->where('important', true)->whereNull('acknowledged_at')->update(['acknowledged_at' => now()]);
    }

    private function prefix(MessageThread $thread): string
    {
        return 'message:'.$thread->id.':';
    }
}
