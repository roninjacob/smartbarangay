<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;

/**
 * Notifications created by the two daily commands. Each has a unique event_key per recipient, so a re-run
 * never adds a second copy. Only the appointment-tomorrow reminder is also emailed; queries are chunked.
 */
class ScheduledNotifications
{
    public const ADMIN_DAILY_SUMMARY = 'admin.daily_summary';

    public const RESIDENT_APPOINTMENT_REMINDER = 'resident.appointment_reminder';

    public const RESIDENT_PICKUP_REMINDER = 'resident.pickup_reminder';

    /** Days after the document became Ready for Pickup. */
    public const PICKUP_REMINDER_DAYS = [3, 7];

    public function __construct(
        private readonly ScheduleAvailability $availability,
        private readonly ScheduleChangeNotices $scheduleNotices,
        private readonly ReservationFollowups $followups,
        private readonly NotificationStore $store,
        private readonly ResidentEmails $emails,
    ) {}

    /** Summary wording per attention item, in display order (appointments first). */
    private const SUMMARY_PARTS = [
        'today' => ['appointment', 'appointments'],
        'requests_review' => ['request to review', 'requests to review'],
        'residents_resubmitted' => ['resubmitted residency', 'resubmitted residencies'],
        'residents_review' => ['resident to review', 'residents to review'],
        'messages' => ['conversation waiting for the office', 'conversations waiting for the office'],
        'rejected_residents' => ['active request of a rejected resident', 'active requests of rejected residents'],
        'deactivated_residents' => ['active request of a deactivated resident', 'active requests of deactivated residents'],
        'not_collected' => ['document not collected', 'documents not collected'],
        'past_not_reviewed' => ['past appointment not reviewed', 'past appointments not reviewed'],
        'past_not_ready' => ['past appointment not ready', 'past appointments not ready'],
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
        $this->store->eachAdmin(function (User $admin) use ($key, $message, &$created): void {
            $created += (int) $this->store->put($admin, $key, self::ADMIN_DAILY_SUMMARY, 'operational_update', 'Daily Summary', $message);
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
     * Appointment-tomorrow reminders (once per reservation) and document-not-collected reminders (day 3 and day 7).
     *
     * @return array{tomorrow: int, uncollected: int}
     */
    public function residentReminders(CarbonImmutable $now): array
    {
        return ['tomorrow' => $this->appointmentReminders($now->addDay()), 'uncollected' => $this->pickupReminders($now)];
    }

    /** A closed date or a turned-off session gets the schedule-change notice instead of "your appointment is tomorrow". */
    private function appointmentReminders(CarbonImmutable $tomorrow): int
    {
        $created = 0;
        $closed = $this->availability->closedDates($tomorrow, $tomorrow) !== [];
        Reservation::appointmentReminderDue($tomorrow)->with(['service:id,name', 'user', 'schedule'])->chunkById(100, function ($reservations) use ($closed, &$created) {
            foreach ($reservations as $reservation) {
                if ($closed || ! $reservation->schedule->is_active) {
                    $this->scheduleNotices->notify([$reservation], $closed);

                    continue;
                }
                $start = $reservation->appointment_starts_at;
                $ready = $reservation->status === ReservationStatus::ReadyForPickup;
                $stored = $this->store->put($reservation->user, 'reminder:appointment:'.$reservation->id,
                    self::RESIDENT_APPOINTMENT_REMINDER, $ready ? 'action_required' : 'status_update', 'Appointment Tomorrow',
                    'Reminder: your '.$reservation->service->name.' appointment is tomorrow, '.$start->format('F j, Y')
                        .($reservation->appointment_session ? ', '.$reservation->appointment_time_range : ' at '.$start->format('g:i A')).'. '
                        .($ready ? 'Bring your QR ticket.' : 'Your document is still being prepared. You will be notified when it is ready for pickup.'),
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name]);
                if ($stored) {
                    $created++;
                    $this->emails->appointmentTomorrow($reservation, $ready);
                }
            }
        });

        return $created;
    }

    /**
     * Counted in Philippine days from the day the document became Ready, and only once the appointment day has passed.
     * A late or repeated run sends at most the newest reminder that is due, never two at once.
     */
    private function pickupReminders(CarbonImmutable $now): int
    {
        $created = 0;
        Reservation::uncollectedBefore($now)->withReadyAt()->with(['service:id,name', 'user'])->chunkById(100, function ($reservations) use ($now, &$created) {
            foreach ($reservations as $reservation) {
                $readyOn = $reservation->ready_at !== null ? CarbonImmutable::parse($reservation->ready_at, 'UTC')->setTimezone('Asia/Manila')
                    : CarbonImmutable::parse($reservation->appointment_date->toDateString(), 'Asia/Manila');
                $days = (int) $readyOn->startOfDay()->diffInDays($now->setTimezone('Asia/Manila')->startOfDay());
                $due = collect(self::PICKUP_REMINDER_DAYS)->filter(fn (int $day) => $days >= $day)->max();
                if ($due === null) {
                    continue;
                }
                $created += (int) $this->store->put($reservation->user, 'reminder:uncollected:'.$reservation->id.':day'.$due,
                    self::RESIDENT_PICKUP_REMINDER, 'action_required', 'Document Waiting for Pickup',
                    'Your '.$reservation->service->name.' document is waiting at the Barangay Calayo hall. '
                        .($this->followups->markMissedBlock($reservation) === null
                            ? 'Please collect it soon, or it may be cancelled as a missed appointment.'
                            : 'Please collect it during office hours. Bring your QR ticket and a valid ID.'),
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name]);
            }
        });

        return $created;
    }
}
