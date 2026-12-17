<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyCorrectionField;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The resident Home "Needs your attention" list, most urgent first. Most items follow the current state, so they
 * stay until the matter is resolved; the rest (an ended request, a cancellation decision) stay until the resident
 * acknowledges them in the pop-up, in the notification or by opening the request.
 */
class ResidentAttention
{
    public const SITIO_TEXT = 'Choose your sitio in your profile so your address is complete.';

    /** Important notices without a state of their own to follow. */
    private const UNTIL_ACKNOWLEDGED = ['resident.request_rejected', 'resident.request_cancelled', 'resident.cancellation_review', PickupPlans::DAY_CLOSED_TYPE];

    public function __construct(private readonly ScheduleAvailability $availability, private readonly ScheduleChangeNotices $scheduleNotices) {}

    /** @return list<AttentionItem> */
    public function items(User $resident): array
    {
        $now = CarbonImmutable::now('Asia/Manila');
        $status = $resident->residency_status;
        $ready = $resident->reservations()->withStatus(ReservationStatus::ReadyForPickup->value)->count();
        $next = $resident->reservations()->nextAppointment($now)->with('service:id,name')->first();
        $review = in_array($status, [ResidencyStatus::NeedsCorrection, ResidencyStatus::Rejected], true) ? $resident->latestResidencyReview() : null;
        $fields = implode(', ', array_map(fn (ResidencyCorrectionField $field) => $field->label(), $review?->correctionFields() ?? []));
        $profile = route('resident.profile.edit');

        return AttentionItem::visible([
            ...$this->scheduleChanges($resident, $now),
            new AttentionItem('rejected', 'Your residency was not approved', (int) ($status === ResidencyStatus::Rejected), AttentionItem::URGENT,
                $review?->resident_message ?: 'You cannot submit new requests. Open your profile to see how to ask for another review.',
                $profile.'#residency', 'Request review again', 'x-circle', showCount: false),
            new AttentionItem('correction', ResidencyStatus::NeedsCorrection->label(), (int) ($status === ResidencyStatus::NeedsCorrection), AttentionItem::URGENT,
                ($fields !== '' ? 'Please correct: '.$fields.'. ' : '').($review?->resident_message ?: 'Open your profile to see what the office asked you to correct.'),
                $profile.'#residency', 'Correct my profile', 'account', showCount: false),
            ...$this->corrections($resident),
            ...$this->notices($resident),
            ...$this->messages($resident),
            new AttentionItem('ready', 'Your document is ready — visit the barangay hall', $ready, AttentionItem::ACTION,
                'Come to the Barangay Calayo hall with your QR ticket and a valid ID.',
                route('resident.qr-tickets.index'), 'Open QR tickets', 'qr', showCount: $ready > 1),
            new AttentionItem('sitio', 'Choose your sitio', (int) $resident->needsSitio(), AttentionItem::ACTION,
                self::SITIO_TEXT, route('resident.profile.edit').'#personal-heading', 'Open profile', 'globe', showCount: false),
            new AttentionItem('residency_pending', ResidencyStatus::Pending->label(), (int) ($resident->residency_status === ResidencyStatus::Pending), AttentionItem::INFO,
                'The barangay office will review your residency. You can update your profile and track your requests.',
                route('resident.profile.edit'), 'View profile', 'users', showCount: false),
            new AttentionItem('upcoming', $next ? 'Upcoming appointment: '.$next->appointment_starts_at->format('M j, Y').', '
                .($next->appointment_session ? $next->appointment_time_range : $next->appointment_starts_at->format('g:i A')) : 'Upcoming appointment', (int) ($next !== null), AttentionItem::INFO,
                $next ? $next->service->name.' request #'.$next->id.'. Philippine time.' : '',
                $next ? route('resident.reservations.show', $next) : route('resident.reservations.index'), 'View request', 'calendar', showCount: false),
        ]);
    }

    /** Booked days that were closed and sessions that were turned off. */
    private function scheduleChanges(User $resident, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $closed = array_keys($this->availability->closedDates($today, $today->addYear()));

        return $resident->reservations()->needingScheduleAction($today, $closed)->with(['schedule', 'service:id,name', 'arrival'])->oldestFirst()->get()
            ->filter(fn ($reservation) => $this->scheduleNotices->applies($reservation))
            ->map(fn ($reservation) => new AttentionItem('schedule_change', 'Your appointment needs a change', 1, AttentionItem::URGENT,
                $reservation->service->name.' request #'.$reservation->id.': '.$this->scheduleNotices->notice($reservation),
                route('resident.reservations.show', $reservation), 'Open request', 'calendar', showCount: false))->values()->all();
    }

    /** Requests the office returned. They stay here until they are corrected. */
    private function corrections(User $resident): array
    {
        return $resident->reservations()->waitingForCorrection()->with('service:id,name')->oldestFirst()->get()
            ->map(fn ($reservation) => new AttentionItem('request_correction', 'Please correct your request', 1, AttentionItem::URGENT,
                $reservation->service->name.' request #'.$reservation->id.'. The office wrote what to correct.',
                route('resident.reservations.edit', $reservation), 'Correct my request', 'edit', showCount: false))->values()->all();
    }

    private function notices(User $resident): array
    {
        return $resident->unacknowledgedNotices()->whereIn('type', self::UNTIL_ACKNOWLEDGED)->limit(5)->get()
            ->map(fn (DatabaseNotification $notice) => new AttentionItem('notice', (string) $notice->data['title'], 1, AttentionItem::ACTION,
                (string) $notice->data['message'], ...(count($notice->data['book_again'] ?? []) === 1
                    ? [route('resident.reservations.book-again', (int) $notice->data['reservation_id']), 'Book again', 'calendar']
                    : [route('resident.reservations.show', (int) $notice->data['reservation_id']), 'Open request', 'document']), showCount: false))->all();
    }

    private function messages(User $resident): array
    {
        $threads = $resident->messageThreads()->unreadBy(UserRole::Resident)->latest('last_message_id')->get(['id', 'reservation_id']);
        $count = $threads->count();

        return [new AttentionItem('messages', $count > 1 ? 'New messages from the office' : 'New message from the office', $count, AttentionItem::ACTION,
            'The barangay office wrote to you. Read it and reply if needed.',
            $count > 1 ? route('resident.messages.index') : (string) $threads->first()?->residentUrl(), $count > 1 ? 'Open messages' : 'Read message', 'mail', showCount: $count > 1)];
    }
}
