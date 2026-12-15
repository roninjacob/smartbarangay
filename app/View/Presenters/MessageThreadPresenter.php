<?php

namespace App\View\Presenters;

use App\Enums\UserRole;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\Reservation;
use App\Models\User;
use App\Services\MessageThreads;
use App\Support\MessageText;
use Illuminate\Support\Collection;

/**
 * One conversation as one side sees it. Residents see office messages as "Barangay Calayo Office"; only admins see
 * which admin wrote. The page and the live update (toArray rows) use the same values. Runs no queries.
 */
final class MessageThreadPresenter
{
    public const OFFICE = 'Barangay Calayo Office';

    /** @param  Collection<int, Message>  $messages  oldest first, with their sender when an admin reads them */
    public function __construct(
        private readonly User $viewer,
        private readonly User $resident,
        private readonly ?Reservation $reservation,
        private readonly ?MessageThread $thread,
        private readonly Collection $messages,
        private readonly bool $open,
        private readonly int $readBefore = 0,
    ) {}

    public function isOffice(): bool
    {
        return $this->viewer->role === UserRole::Admin;
    }

    public function title(): string
    {
        return $this->isOffice() ? 'Messages with the resident' : 'Messages with the barangay office';
    }

    public function subtitle(): string
    {
        return ($this->reservation ? 'About this request.' : 'About the residency review.').' Messages are kept as a record and cannot be edited or deleted.';
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    public function closedNotice(): string
    {
        return MessageThreads::CLOSED;
    }

    public function emptyText(): string
    {
        return match (true) {
            ! $this->open => 'No messages were sent about this request.',
            $this->isOffice() => 'No messages yet. Write to the resident when something is unclear or missing.',
            default => 'No messages yet. Ask the office here when something is not clear.',
        };
    }

    public function placeholder(): string
    {
        return $this->isOffice() ? 'Write to '.$this->resident->name : 'Write your question or answer';
    }

    /** The resident is waiting and no admin has answered; offers "No reply needed". */
    public function canMarkHandled(): bool
    {
        return $this->isOffice() && $this->thread !== null && $this->thread->last_message_id > 0 && $this->thread->isAwaitingReply();
    }

    public function handledUrl(): string
    {
        return route('admin.messages.handled', $this->thread->id);
    }

    /** Sending (POST) and live updates (GET) share one address. */
    public function url(): string
    {
        return match (true) {
            $this->reservation !== null => route($this->viewer->role->value.'.reservations.messages.store', $this->reservation->id),
            $this->isOffice() => route('admin.users.messages.store', $this->resident->id),
            default => route('resident.residency.messages.store'),
        };
    }

    /** Messages from the other side that this side had not read before opening the page. */
    public function newCount(): int
    {
        return $this->messages->filter(fn (Message $message) => $this->isNew($message))->count();
    }

    private function isNew(Message $message): bool
    {
        return $message->id > $this->readBefore && $message->from_office !== $this->isOffice();
    }

    public function lastId(): int
    {
        return (int) ($this->messages->last()?->id ?? 0);
    }

    /** @return list<array{id: int, mine: bool, new: bool, author: string, time: string, iso: string, parts: list<array{text: string, href: ?string}>}> */
    public function rows(): array
    {
        return $this->messages->map(fn (Message $message) => [
            'id' => $message->id,
            'mine' => $message->from_office === $this->isOffice(),
            'new' => $this->isNew($message),
            'author' => $this->author($message),
            'time' => $message->sent_at->timezone('Asia/Manila')->format('M j, Y, g:i A'),
            'iso' => $message->sent_at->toIso8601String(),
            'parts' => MessageText::parts($message->body),
        ])->values()->all();
    }

    private function author(Message $message): string
    {
        if ($message->from_office) {
            return $this->isOffice() ? self::OFFICE.' · '.($message->sender?->name ?? 'Former account') : self::OFFICE;
        }

        return $this->isOffice() ? $this->resident->name : 'You';
    }
}
