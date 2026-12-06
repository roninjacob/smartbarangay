<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\User;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Notifications created by the two daily commands. Each has a unique event_key per recipient, so a re-run
 * never adds a second copy. Never sends email; queries are chunked.
 */
class ScheduledNotifications
{
    public const ADMIN_DAILY_SUMMARY = 'admin.daily_summary';

    public const RESIDENT_APPOINTMENT_REMINDER = 'resident.appointment_reminder';

    public const RESIDENT_PICKUP_REMINDER = 'resident.pickup_reminder';

    /** Summary wording per attention item, in display order (appointments first). */
    private const SUMMARY_PARTS = [
        'today' => ['appointment', 'appointments'],
        'requests_review' => ['request to review', 'requests to review'],
        'residents_review' => ['resident to review', 'residents to review'],
        'not_collected' => ['document not collected', 'documents not collected'],
        'past_not_reviewed' => ['past appointment not reviewed', 'past appointments not reviewed'],
        'pickup_unfinished' => ['pickup not finished', 'pickups not finished'],
        'prepare' => ['document to prepare', 'documents to prepare'],
        'cancellations' => ['cancellation request', 'cancellation requests'],
        'payment_check' => ['payment to check', 'payments to check'],
        'setup_schedule' => 'no open schedule in the next 7 days',
        'setup_fee' => ['service without a fee', 'services without a fee'],
        'setup_sitio' => 'no active sitio',
    ];

    /** One summary per notifiable admin per Philippine day, only when an urgent or action item exists. Returns how many were created. */
    public function adminDailySummary(AdminAttention $attention, CarbonImmutable $now): int
    {
        $items = $attention->items(fresh: true);
        if (! collect($items)->contains(fn (AttentionItem $item) => $item->severity !== AttentionItem::INFO)) {
            return 0;
        }
        $message = self::summaryMessage($items);
        $key = 'system:daily-summary:'.$now->toDateString();
        $created = 0;
        User::notifiableAdmins()->chunkById(100, function ($admins) use ($key, $message, &$created) {
            foreach ($admins as $admin) {
                $created += (int) $this->persist($admin, $key, self::ADMIN_DAILY_SUMMARY, 'operational_update', 'Daily Summary', $message, []);
            }
        });

        return $created;
    }

    /** @param  list<AttentionItem>  $items */
    public static function summaryMessage(array $items): string
    {
        $counts = collect($items)->mapWithKeys(fn (AttentionItem $item) => [$item->key => $item->count]);
        $parts = [];
        foreach (self::SUMMARY_PARTS as $key => $wording) {
            $count = $counts[$key] ?? 0;
            if ($count > 0) {
                // A plain string is a yes/no setup issue; a pair is "1 thing" / "2 things".
                $parts[] = is_string($wording) ? $wording : $count.' '.($count === 1 ? $wording[0] : $wording[1]);
            }
        }

        return 'Today: '.implode(' · ', $parts).'.';
    }

    /**
     * Appointment-tomorrow and document-not-collected reminders, once per reservation each.
     *
     * @return array{tomorrow: int, uncollected: int}
     */
    public function residentReminders(CarbonImmutable $now): array
    {
        $created = ['tomorrow' => 0, 'uncollected' => 0];
        Reservation::appointmentReminderDue($now->addDay())->with(['service:id,name', 'user'])->chunkById(100, function ($reservations) use (&$created) {
            foreach ($reservations as $reservation) {
                $start = $reservation->appointment_starts_at;
                $created['tomorrow'] += (int) $this->persist($reservation->user, 'reminder:appointment:'.$reservation->id,
                    self::RESIDENT_APPOINTMENT_REMINDER, 'action_required', 'Appointment Tomorrow',
                    'Reminder: your '.$reservation->service->name.' appointment is tomorrow, '.$start->format('F j, Y')
                        .($reservation->appointment_session ? ', '.$reservation->appointment_time_range : ' at '.$start->format('g:i A')).'. Bring your QR ticket.',
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name]);
            }
        });
        Reservation::uncollectedBefore($now)->with(['service:id,name', 'user'])->chunkById(100, function ($reservations) use (&$created) {
            foreach ($reservations as $reservation) {
                $created['uncollected'] += (int) $this->persist($reservation->user, 'reminder:uncollected:'.$reservation->id,
                    self::RESIDENT_PICKUP_REMINDER, 'action_required', 'Document Waiting for Pickup',
                    'Your '.$reservation->service->name.' document is waiting at the Barangay Calayo hall. Please collect it soon, or it may be cancelled as a missed appointment.',
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name]);
            }
        });

        return $created;
    }

    /** True when a new notification was stored; false when this recipient already has this event. */
    private function persist(User $recipient, string $key, string $type, string $category, string $title, string $message, array $context): bool
    {
        return $recipient->notifications()->firstOrCreate(['event_key' => $key], [
            'id' => (string) Str::uuid(), 'type' => $type,
            'data' => [...$context, 'category' => $category, 'title' => $title, 'message' => $message],
            'read_at' => null,
        ])->wasRecentlyCreated;
    }
}
