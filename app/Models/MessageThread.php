<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One conversation about one request, or about one resident's residency (reservation_id is null). It has two sides,
 * the resident and the office; each side keeps the id of the last message it read.
 */
class MessageThread extends Model
{
    /** Admin inbox filters and their labels. */
    public const FILTERS = ['unread' => 'Unread', 'awaiting' => 'Awaiting reply', 'all' => 'All'];

    protected $fillable = ['thread_key', 'user_id', 'reservation_id', 'last_message_id', 'last_from_office', 'last_message_at',
        'resident_read_id', 'office_read_id', 'office_handled_id'];

    protected function casts(): array
    {
        return ['last_from_office' => 'boolean', 'last_message_at' => 'immutable_datetime',
            'last_message_id' => 'integer', 'resident_read_id' => 'integer', 'office_read_id' => 'integer', 'office_handled_id' => 'integer'];
    }

    public static function keyFor(User $resident, ?Reservation $reservation): string
    {
        return $reservation ? 'reservation:'.$reservation->id : 'residency:'.$resident->id;
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function latestMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }

    public static function readColumn(UserRole $side): string
    {
        return $side === UserRole::Admin ? 'office_read_id' : 'resident_read_id';
    }

    /** The page where the resident reads and answers this conversation. */
    public function residentUrl(): string
    {
        return ($this->reservation_id ? route('resident.reservations.show', $this->reservation_id) : route('resident.profile.edit')).'#messages';
    }

    /** Request threads close with their request; the residency thread stays open. */
    public function isOpen(): bool
    {
        return $this->reservation_id === null
            || in_array($this->reservation->status, ReservationStatus::occupyingStatuses(), true);
    }

    public function isAwaitingReply(): bool
    {
        return ! $this->last_from_office && $this->last_message_id > $this->office_handled_id && $this->isOpen();
    }

    /** Threads whose newest message is from the other side and not read yet. Writing a message also reads the thread. */
    public function scopeUnreadBy(Builder $query, UserRole $side): Builder
    {
        return $query->where('last_from_office', $side !== UserRole::Admin)
            ->whereColumn('last_message_id', '>', self::readColumn($side));
    }

    /** The resident wrote last, the conversation is open and no admin replied or marked it as handled. */
    public function scopeAwaitingReply(Builder $query): Builder
    {
        return $query->where('last_from_office', false)->whereColumn('last_message_id', '>', 'office_handled_id')
            ->where(fn (Builder $open) => $open->whereNull('reservation_id')
                ->orWhereHas('reservation', fn (Builder $reservation) => $reservation->occupyingSlot()));
    }

    /** What the office still has to look at: unread or awaiting a reply (nav badge, Needs action). */
    public function scopeNeedsOffice(Builder $query): Builder
    {
        return $query->where(fn (Builder $either) => $either->unreadBy(UserRole::Admin)->orWhere(fn (Builder $awaiting) => $awaiting->awaitingReply()));
    }

    /** Adds unread_count: messages of the other side after this side's last read one. */
    public function scopeWithUnreadCount(Builder $query, UserRole $side): Builder
    {
        return $query->withCount(['messages as unread_count' => fn (Builder $message) => $message
            ->where('from_office', $side !== UserRole::Admin)->whereColumn('messages.id', '>', 'message_threads.'.self::readColumn($side))]);
    }

    public function scopeInboxFilter(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'unread' => $query->unreadBy(UserRole::Admin),
            'awaiting' => $query->awaitingReply(),
            default => $query,
        };
    }

    /** @return array<string, int> Conversations per inbox filter. */
    public static function filterCounts(): array
    {
        return array_map(fn (string $filter) => self::query()->inboxFilter($filter)->count(), array_combine(array_keys(self::FILTERS), array_keys(self::FILTERS)));
    }

    /** The resident's Messages page: unread first, then the newest activity. */
    public function scopeResidentOrder(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN last_from_office = 1 AND last_message_id > resident_read_id THEN 0 ELSE 1 END')
            ->orderByDesc('last_message_id');
    }

    /** Unread first, then awaiting a reply, then the rest; newest message first inside each group. */
    public function scopeInboxOrder(Builder $query): Builder
    {
        $open = array_map(fn (ReservationStatus $status) => $status->value, ReservationStatus::occupyingStatuses());
        $marks = implode(', ', array_fill(0, count($open), '?'));

        return $query->orderByRaw("CASE WHEN last_from_office = 0 AND last_message_id > office_read_id THEN 0
            WHEN last_from_office = 0 AND last_message_id > office_handled_id AND (reservation_id IS NULL OR EXISTS (
                SELECT 1 FROM reservations r WHERE r.id = message_threads.reservation_id AND r.status IN ($marks))) THEN 1 ELSE 2 END", $open)
            ->orderByDesc('last_message_id');
    }
}
