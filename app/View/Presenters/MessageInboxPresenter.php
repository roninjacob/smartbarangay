<?php

namespace App\View\Presenters;

use App\Models\MessageThread;
use App\Support\ManilaDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** The admin Messages page: filter chips and one row per conversation. Runs no queries. */
final class MessageInboxPresenter
{
    /** @param  array<string, int>  $counts  per MessageThread::FILTERS key */
    public function __construct(private readonly LengthAwarePaginator $threads, private readonly string $filter, private readonly array $counts) {}

    /** @return list<array{key: string, label: string, count: int, url: string, current: bool}> */
    public function chips(): array
    {
        return array_map(fn (string $key) => ['key' => $key, 'label' => MessageThread::FILTERS[$key], 'count' => $this->counts[$key],
            'url' => route('admin.messages.index', $key === 'all' ? [] : ['filter' => $key]), 'current' => $key === $this->filter], array_keys(MessageThread::FILTERS));
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return collect($this->threads->items())->map(fn (MessageThread $thread) => [
            'id' => $thread->id,
            'resident' => $thread->resident,
            'about' => $thread->reservation ? $thread->reservation->service->name.' · Request #'.$thread->reservation_id : 'Residency review',
            'icon' => $thread->reservation ? 'document' : 'users',
            'excerpt' => ($thread->last_from_office ? 'Office: ' : '').Str::limit(Str::squish((string) $thread->latestMessage?->body), 120),
            'office' => $thread->last_from_office,
            'iso' => $thread->last_message_at->toIso8601String(),
            'time' => ManilaDay::label($thread->last_message_at).', '.$thread->last_message_at->timezone('Asia/Manila')->format('g:i A'),
            'unread' => (int) $thread->unread_count,
            'awaiting' => $thread->isAwaitingReply(),
            'closed' => ! $thread->isOpen(),
            'url' => ($thread->reservation_id ? route('admin.reservations.show', $thread->reservation_id) : route('admin.users.show', $thread->user_id)).'#messages',
        ])->all();
    }

    /** @return array{title: string, text: string} */
    public function emptyState(): array
    {
        return match ($this->filter) {
            'unread' => ['title' => 'No unread messages', 'text' => 'Every message from a resident has been opened.'],
            'awaiting' => ['title' => 'Nobody is waiting for a reply', 'text' => 'New questions from residents will appear here.'],
            default => ['title' => 'No messages yet', 'text' => 'Open a request or a resident to start a conversation.'],
        };
    }
}
