<?php

namespace App\View\Presenters;

use App\Models\MessageThread;
use App\Support\ManilaDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** Messages page ng resident: isang row bawat sariling conversation. Walang query. */
final class ResidentMessagesPresenter
{
    public function __construct(private readonly LengthAwarePaginator $threads) {}

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return collect($this->threads->items())->map(fn (MessageThread $thread) => [
            'id' => $thread->id,
            'title' => $thread->reservation ? 'Request #'.$thread->reservation_id.' · '.$thread->reservation->service->name : 'Residency review',
            'icon' => $thread->reservation ? 'document' : 'users',
            'excerpt' => ($thread->last_from_office ? '' : 'You: ').Str::limit(Str::squish((string) $thread->latestMessage?->body), 120),
            'iso' => $thread->last_message_at->toIso8601String(),
            'time' => ManilaDay::label($thread->last_message_at).', '.$thread->last_message_at->timezone('Asia/Manila')->format('g:i A'),
            'unread' => (int) $thread->unread_count,
            'closed' => ! $thread->isOpen(),
            'url' => $thread->residentUrl(),
        ])->all();
    }
}
