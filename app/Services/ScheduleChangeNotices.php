<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Kina-cancel ng pagsara ng araw ang bookings (ClosedDayBookings). Ito ay para sa iilang naiiwang bukas sa saradong
 * araw at sa lumang bookings na naka-off ang session: isang in-app notification at isang email bawat request (unique
 * event_key) at ang notice sa request page. Walang binabagong booking dito.
 */
class ScheduleChangeNotices
{
    public const TYPE = 'resident.schedule_change';

    public function __construct(private readonly ScheduleAvailability $availability, private readonly NotificationStore $store, private readonly ResidentEmails $emails) {}

    /** Notice para sa request ngayon, o null kapag tuloy pa ang appointment o sarado/tapos na. */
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

    /**
     * Paparating pa ang pagbisita: hindi pa tapos ang session, at wala pa ang resident o sa ibang araw siya darating.
     */
    public function applies(Reservation $reservation, ?CarbonInterface $now = null): bool
    {
        return ! $reservation->hasOtherPickupDay() && ! $reservation->schedule->endedBy($this->availability->now($now)) && $reservation->arrival === null;
    }

    /**
     * Isang beses lang sinasabihan ang may-ari ng bawat request, kahit ilang beses binago ang petsa.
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
