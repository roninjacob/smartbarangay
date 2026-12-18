<?php

namespace App\View\Presenters;

use App\Enums\UserRole;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\Reservation;
use App\Models\User;
use App\Services\MessageThreads;
use App\Support\ManilaDay;
use App\Support\MessageText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Isang conversation ayon sa isang side. Nakikita ng residents ang office messages bilang "Barangay Calayo Office";
 * admins lang ang nakakakita kung sinong admin ang sumulat. Parehong rows ang pinapadala ng live update; tinutuloy ng
 * message-thread.js ang grouping. Walang query.
 */
final class MessageThreadPresenter
{
    public const OFFICE = 'Barangay Calayo Office';

    /** Iisang pangalan at oras ang messages ng isang sender kapag ganito kalapit sa una. */
    public const GROUP_MINUTES = 5;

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

    /** Naghihintay ang resident at wala pang sumasagot na admin; may "No reply needed". */
    public function canMarkHandled(): bool
    {
        return $this->isOffice() && $this->thread !== null && $this->thread->last_message_id > 0 && $this->thread->isAwaitingReply();
    }

    public function handledUrl(): string
    {
        return route('admin.messages.handled', $this->thread->id);
    }

    /** Iisang address ang pag-send (POST) at live updates (GET). */
    public function url(): string
    {
        return match (true) {
            $this->reservation !== null => route($this->viewer->role->value.'.reservations.messages.store', $this->reservation->id),
            $this->isOffice() => route('admin.users.messages.store', $this->resident->id),
            default => route('resident.residency.messages.store'),
        };
    }

    /** Messages galing sa kabilang side na hindi pa nababasa bago buksan ang page. */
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

    /** @return list<array{id: int, mine: bool, new: bool, author: string, time: string, iso: string, day: string, parts: list<array{text: string, href: ?string}>}> */
    public function rows(): array
    {
        return $this->messages->map(fn (Message $message) => [
            'id' => $message->id,
            'mine' => $message->from_office === $this->isOffice(),
            'new' => $this->isNew($message),
            'author' => $this->author($message),
            'time' => $message->sent_at->timezone('Asia/Manila')->format('g:i A'),
            'day' => ManilaDay::key($message->sent_at),
            'iso' => $message->sent_at->toIso8601String(),
            'parts' => MessageText::parts($message->body),
        ])->values()->all();
    }

    /**
     * Rows ayon sa page: "day" ay bagong araw, "head" ay simula ng group na may pangalan at oras, "group" ay kailan
     * nagsimula ang group.
     *
     * @return list<array<string, mixed>>
     */
    public function groupedRows(): array
    {
        $previous = null;

        return array_map(function (array $row) use (&$previous) {
            $sent = CarbonImmutable::parse($row['iso']);
            $newDay = $previous === null || $previous['day'] !== $row['day'];
            $head = $newDay || $previous['author'] !== $row['author']
                || $sent->greaterThan(CarbonImmutable::parse($previous['group'])->addMinutes(self::GROUP_MINUTES));

            return $previous = [...$row, 'head' => $head, 'group' => $head ? $row['iso'] : $previous['group'],
                'dayLabel' => $newDay ? ManilaDay::label($sent) : null];
        }, $this->rows());
    }

    private function author(Message $message): string
    {
        if ($message->sender_id === $this->viewer->id) {
            return 'You';
        }
        if ($message->from_office) {
            return $this->isOffice() ? self::OFFICE.' · '.($message->sender?->name ?? 'Former account') : self::OFFICE;
        }

        return $this->resident->name;
    }
}
