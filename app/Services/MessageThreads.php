<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\Reservation;
use App\Models\User;
use App\Support\ActivityEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Two-way messages tungkol sa isang request o sa residency ng resident. Kahit sinong admin ay sumusulat para sa office;
 * ang resident ay sa sarili lang niyang request o residency. Hindi binabago ang messages.
 */
class MessageThreads
{
    /** Bawat tao at bawat conversation. */
    public const MAX_MESSAGES = 10;

    public const WINDOW_MINUTES = 10;

    public const CLOSED = 'This conversation is closed because the request has ended. You can still read it.';

    public function __construct(private readonly AccountEligibility $accounts, private readonly MessageNotifications $notifications,
        private readonly ResidentEmails $emails, private readonly ActivityRecorder $activity) {}

    /** Sine-save ang message tungkol sa request (may lock, limit at notifications). */
    public function aboutReservation(User $sender, int $reservationId, string $body): Message
    {
        return DB::transaction(function () use ($sender, $reservationId, $body) {
            $sender = $this->accounts->lock($sender, $sender->role);
            $reservation = Reservation::when($sender->role === UserRole::Resident, fn ($query) => $query->where('user_id', $sender->id))
                ->lockForUpdate()->findOrFail($reservationId);
            if (! in_array($reservation->status, ReservationStatus::occupyingStatuses(), true)) {
                throw ValidationException::withMessages(['body' => self::CLOSED]);
            }

            return $this->append($sender, $reservation->user, $reservation, $body);
        });
    }

    /** Sine-save ang message tungkol sa residency. */
    public function aboutResidency(User $sender, int $residentId, string $body): Message
    {
        return DB::transaction(function () use ($sender, $residentId, $body) {
            $sender = $this->accounts->lock($sender, $sender->role);
            $resident = User::residents()->when($sender->role === UserRole::Resident, fn ($query) => $query->whereKey($sender->id))->findOrFail($residentId);

            return $this->append($sender, $resident, null, $body);
        });
    }

    /** Message kapag kailangan munang maghintay bago mag-send ulit. */
    public static function waitMessage(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return 'You sent many messages in a short time. Please wait about '.$minutes.' '.($minutes === 1 ? 'minute' : 'minutes')
            .', then send this one again. Your text is still in the box.';
    }

    /** Minamarkahang nabasa ng side ng tumitingin hanggang sa pinakabagong message, pati notifications. */
    public function markRead(?MessageThread $thread, User $viewer): void
    {
        if ($thread === null) {
            return;
        }
        $column = MessageThread::readColumn($viewer->role);
        if ($thread->{$column} < $thread->last_message_id) {
            MessageThread::whereKey($thread->id)->where($column, '<', $thread->last_message_id)->update([$column => $thread->last_message_id]);
            $this->notifications->clear($thread, $viewer->role === UserRole::Admin);
        }
    }

    /** "No reply needed": nakita na ng office ang huling message at hindi na sasagutin. */
    public function markHandled(MessageThread $thread): void
    {
        $thread->update(['office_handled_id' => $thread->last_message_id, 'office_read_id' => $thread->last_message_id]);
        $this->notifications->clear($thread, true);
    }

    private function append(User $sender, User $resident, ?Reservation $reservation, string $body): Message
    {
        $office = $sender->role === UserRole::Admin;
        $thread = MessageThread::firstOrCreate(['thread_key' => MessageThread::keyFor($resident, $reservation)],
            ['user_id' => $resident->id, 'reservation_id' => $reservation?->id]);
        $thread = MessageThread::lockForUpdate()->findOrFail($thread->id);
        $limit = 'messages:'.$sender->id.':'.$thread->id;
        if (! RateLimiter::attempt($limit, self::MAX_MESSAGES, fn () => true, self::WINDOW_MINUTES * 60)) {
            throw ValidationException::withMessages(['body' => self::waitMessage(RateLimiter::availableIn($limit))]);
        }
        $message = (new Message)->forceFill(['message_thread_id' => $thread->id, 'sender_id' => $sender->id,
            'from_office' => $office, 'body' => $body, 'sent_at' => now('UTC')]);
        $message->save();
        $thread->update(['last_message_id' => $message->id, 'last_from_office' => $office, 'last_message_at' => $message->sent_at,
            MessageThread::readColumn($sender->role) => $message->id, ...($office ? ['office_handled_id' => $message->id] : [])]);
        $this->notifications->clear($thread, $office);
        // Sino ang nag-message sa aling conversation; hindi kailanman ang laman.
        $this->activity->record($reservation ? ActivityEvents::REQUEST_MESSAGE_SENT : ActivityEvents::RESIDENCY_MESSAGE_SENT,
            $sender->id, $reservation?->id ?? $resident->id);
        $this->notifications->sent($thread, $message);
        if ($office) {
            $this->emails->officeMessage($thread);
        }

        return $message;
    }
}
