<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Closing a day cancels its bookings (ClosedDayBookings). This is for the few that stay open on a closed day, and for old
 * bookings whose session is off: one in-app notification and one email per request (unique event_key) and the notice on
 * the request page. Bookings themselves are never changed here.
 */
class ScheduleChangeNotices
{
    public const TYPE = 'resident.schedule_change';

    public function __construct(private readonly ScheduleAvailability $availability, private readonly NotificationStore $store, private readonly ResidentEmails $emails) {}

    /** The notice for this request now, or null when its appointment can still go ahead or it is closed or past. */
    public function notice(Reservation $reservation, ?CarbonInterface $now = null): ?string
    {
        $schedule = $reservation->schedule;
        if (! $schedule || ! in_array($reservation->status, ReservationStatus::occupyingStatuses(), true)) {
            return null;
        }
        if (! $this->applies($reservation, $now)) {
            return null;
        }
        $date = $this->availability->day($schedule->date);
        if ($this->availability->closedDates($date, $date) !== []) {
            return $this->message($reservation, true);
        }

        return $schedule->is_active ? null : $this->message($reservation, false);
    }

    /** The visit is still ahead: the session has not ended, and the resident is not there already or coming on another day. */
    public function applies(Reservation $reservation, ?CarbonInterface $now = null): bool
    {
        return ! $reservation->hasOtherPickupDay() && ! $reservation->schedule->endedBy($this->availability->now($now)) && $reservation->arrival === null;
    }

    /**
     * Notifies the owner of each request once, however often the date is changed.
     *
     * @param  iterable<Reservation>  $reservations  affected requests with their schedule and service
     * @return int residents who received a new notification
     */
    public function notify(iterable $reservations, bool $closed): int
    {
        $notified = [];
        DB::transaction(function () use ($reservations, $closed, &$notified): void {
            foreach ($reservations as $reservation) {
                $created = $this->store->put($reservation->user, 'schedule-change:'.$reservation->id, self::TYPE, 'important_status',
                    $closed ? 'Office Closed on Your Appointment' : 'Appointment Session Not Available',
                    'Request #'.$reservation->id.': '.$this->message($reservation, $closed),
                    ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name], important: true);
                if ($created) {
                    $this->emails->scheduleChanged($reservation, $closed);
                    $notified[$reservation->user_id] = true;
                }
            }
        });

        return count($notified);
    }

    private function message(Reservation $reservation, bool $closed): string
    {
        $date = $reservation->schedule->date->format('F j, Y');

        return ($closed ? 'The barangay office is closed on '.$date.'.' : 'Your appointment session on '.$date.' is no longer available.')
            .' Your request stays open and the office will contact you. Please do not visit on that schedule.';
    }
}
