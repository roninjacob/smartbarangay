<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Isang conversation tungkol sa isang request, o tungkol sa residency ng resident (null ang reservation_id). Dalawa ang
 * side, resident at office; bawat side ay may id ng huling message na nabasa niya.
 */
class MessageThread extends Model
{
    /** Filters ng inbox ni admin at ang labels nila. */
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

    /** Page kung saan binabasa at sinasagot ng resident ang conversation. */
    public function residentUrl(): string
    {
        return ($this->reservation_id ? route('resident.reservations.show', $this->reservation_id) : route('resident.profile.edit')).'#messages';
    }

    /** Nagsasara ang thread kasabay ng request; laging bukas ang thread ng residency. */
    public function isOpen(): bool
    {
        return $this->reservation_id === null
            || in_array($this->reservation->status, ReservationStatus::occupyingStatuses(), true);
    }

    public function isAwaitingReply(): bool
    {
        return ! $this->last_from_office && $this->last_message_id > $this->office_handled_id && $this->isOpen();
    }

    /**
     * Query: threads na ang pinakabagong message ay galing sa kabilang side at hindi pa nababasa. Kapag nag-message ka,
     * nababasa mo na rin ang thread.
     */
    public function scopeUnreadBy(Builder $query, UserRole $side): Builder
    {
        return $query->where('last_from_office', $side !== UserRole::Admin)
            ->whereColumn('last_message_id', '>', self::readColumn($side));
    }

    /**
     * Query: huling nag-message ang resident, bukas ang conversation, at wala pang admin na sumagot o nag-mark na tapos
     * na.
     */
    public function scopeAwaitingReply(Builder $query): Builder
    {
        return $query->where('last_from_office', false)->whereColumn('last_message_id', '>', 'office_handled_id')
            ->where(fn (Builder $open) => $open->whereNull('reservation_id')
                ->orWhereHas('reservation', fn (Builder $reservation) => $reservation->occupyingSlot()));
    }

    /** Query: kailangang tingnan pa ng office (unread o naghihintay ng sagot); para sa nav badge at Needs action. */
    public function scopeNeedsOffice(Builder $query): Builder
    {
        return $query->where(fn (Builder $either) => $either->unreadBy(UserRole::Admin)->orWhere(fn (Builder $awaiting) => $awaiting->awaitingReply()));
    }

    /** Dinadagdag ang unread_count: mga message ng kabilang side pagkatapos ng huling nabasa ng side na ito. */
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

    /** Messages page ng resident: unread muna, tapos pinakabagong activity. */
    public function scopeResidentOrder(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN last_from_office = 1 AND last_message_id > resident_read_id THEN 0 ELSE 1 END')
            ->orderByDesc('last_message_id');
    }

    /** Unread muna, tapos naghihintay ng sagot, tapos ang iba; pinakabagong message muna sa bawat grupo. */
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
