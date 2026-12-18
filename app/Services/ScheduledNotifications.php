<?php

namespace App\Services;

use App\Enums\PickupResponse;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;

/**
 * Notifications na gawa ng dalawang daily commands. May unique event_key bawat tatanggap, kaya hindi nadodoble kapag
 * inulit. Ang reminder lang para bukas ang ini-email din; naka-chunk ang queries.
 */
class ScheduledNotifications
{
    public const ADMIN_DAILY_SUMMARY = 'admin.daily_summary';

    public const RESIDENT_APPOINTMENT_REMINDER = 'resident.appointment_reminder';

    public const RESIDENT_PICKUP_REMINDER = 'resident.pickup_reminder';

    /** Mga araw pagkatapos maging Ready for Pickup ang document. */
    public const PICKUP_REMINDER_DAYS = [3, 7];

    public function __construct(
        private readonly ScheduleAvailability $availability,
        private readonly ScheduleChangeNotices $scheduleNotices,
        private readonly ReservationFollowups $followups,
        private readonly NotificationStore $store,
        private readonly ResidentEmails $emails,
        private readonly PickupPlans $plans,
    ) {}

    /** Wording ng summary bawat attention item, ayon sa order (appointments muna). */
    private const SUMMARY_PARTS = [
        'today' => ['appointment', 'appointments'],
        'print' => ['certificate to print', 'certificates to print'],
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
        'cancellations' => ['cancellation request', 'cancellation requests'],
        'payment_check' => ['payment to check', 'payments to check'],
        'setup_schedule' => 'no open schedule in the next 7 days',
        'setup_fee' => ['service without a fee', 'services without a fee'],
        'setup_sitio' => 'no active sitio',
    ];

    /**
     * Isang summary bawat admin bawat araw (Manila), kapag may urgent o action item lang. Ibinabalik kung ilan ang
     * nagawa.
     */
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
                // Kapag string, yes/no na setup issue; kapag pair, "1 thing" / "2 things".
                $parts[] = is_string($wording) ? $wording : $count.' '.($count === 1 ? $wording[0] : $wording[1]);
            }
        }

        return 'Today: '.implode(' · ', $parts).'.';
    }

    /**
     * Reminders para sa appointment bukas (isang beses bawat request, pati ibang pickup day) at sa hindi pa nakukuhang
     * document (day 3 at day 7).
     *
     * @return array{tomorrow: int, uncollected: int}
     */
    public function residentReminders(CarbonImmutable $now): array
    {
        return ['tomorrow' => $this->appointmentReminders($now->addDay()) + $this->pickupDayReminders($now->addDay()), 'uncollected' => $this->pickupReminders($now)];
    }

    /**
     * Kapag sarado ang petsa o naka-off ang session, schedule-change notice ang ipinapadala imbes na "your appointment
     * is tomorrow". Tinatanong ang resident na hindi pa sumasagot kung darating siya; hindi na ginagalaw ang nagsabing
     * hindi makakapunta.
     */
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
                if ($reservation->pickup_response === PickupResponse::CannotAttend) {
                    continue;
                }
                $ask = $reservation->pickup_response === null && $this->plans->canAnswer($reservation);
                $start = $reservation->appointment_starts_at;
                $ready = $reservation->status === ReservationStatus::ReadyForPickup;
                $stored = $this->store->put($reservation->user, 'reminder:appointment:'.$reservation->id,
                    self::RESIDENT_APPOINTMENT_REMINDER, $ready ? 'action_required' : 'status_update', 'Appointment Tomorrow',
                    'Reminder: your '.$reservation->service->name.' appointment is tomorrow, '.$start->format('F j, Y')
                        .($reservation->appointment_session ? ', '.$reservation->appointment_time_range : ' at '.$start->format('g:i A')).'. '
                        .($ready ? 'Bring your QR ticket and a valid ID.' : 'Your document is still being prepared. You will be notified when it is ready for pickup.')
                        .($ask ? ' Will you come?' : ''),
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name,
                        ...($ask ? ['ask_until' => $this->plans->answersUntil($reservation)->toIso8601String()] : [])], important: $ask);
                if ($stored) {
                    $created++;
                    $this->emails->appointmentTomorrow($reservation, $ready, $ask);
                }
            }
        });

        return $created;
    }

    /**
     * Isang araw bago ang ibang pickup day na pinili ng resident o sine-set ng office. Naianunsyo na ang saradong araw
     * (PickupPlans::closeChosenDays).
     */
    private function pickupDayReminders(CarbonImmutable $tomorrow): int
    {
        $created = 0;
        Reservation::otherPickupDayOn($tomorrow)->with(['service:id,name', 'user', 'schedule'])->chunkById(100, function ($reservations) use ($tomorrow, &$created) {
            foreach ($reservations as $reservation) {
                $ready = $reservation->status === ReservationStatus::ReadyForPickup;
                $stored = $this->store->put($reservation->user, 'reminder:pickup-day:'.$reservation->id.':'.$tomorrow->toDateString(),
                    self::RESIDENT_APPOINTMENT_REMINDER, $ready ? 'action_required' : 'status_update', 'Pickup Day Tomorrow',
                    'Reminder: you will pick up your '.$reservation->service->name.' tomorrow, '.$tomorrow->format('F j, Y').'. '
                        .($ready ? 'Bring your QR ticket and a valid ID.' : 'Your document is still being prepared. You will be notified when it is ready for pickup.'),
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name]);
                if ($stored) {
                    $created++;
                    $this->emails->pickupDayTomorrow($reservation, $ready);
                }
            }
        });

        return $created;
    }

    /**
     * Binibilang sa Manila days mula nang maging Ready ang document, at pagkatapos lang ng araw ng appointment. Kapag
     * late o naulit ang run, pinakabagong reminder lang ang ipinapadala, hindi dalawa.
     */
    private function pickupReminders(CarbonImmutable $now): int
    {
        $created = 0;
        Reservation::uncollectedBefore($now)->withReadyAt()->withExists(['statusHistories as reopened' => fn ($history) => $history->reopened()])->with(['service:id,name', 'user'])->chunkById(100, function ($reservations) use ($now, &$created) {
            foreach ($reservations as $reservation) {
                $readyOn = $reservation->ready_at !== null ? CarbonImmutable::parse($reservation->ready_at, 'UTC')->setTimezone('Asia/Manila')
                    : CarbonImmutable::parse($reservation->appointment_date->toDateString(), 'Asia/Manila');
                $days = (int) $readyOn->startOfDay()->diffInDays($now->setTimezone('Asia/Manila')->startOfDay());
                $due = collect(self::PICKUP_REMINDER_DAYS)->filter(fn (int $day) => $days >= $day)->max();
                if ($due === null) {
                    continue;
                }
                $created += (int) $this->store->put($reservation->user, 'reminder:uncollected:'.$reservation->id.':day'.$due.($reservation->reopened ? ':'.$readyOn->toDateString() : ''),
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
