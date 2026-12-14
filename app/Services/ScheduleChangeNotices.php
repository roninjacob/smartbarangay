<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tells residents that their booked date was closed or their session was turned off: one in-app notification per
 * request (unique event_key) and the notice on the request page. Bookings themselves are never changed here.
 */
class ScheduleChangeNotices
{
    public const TYPE = 'resident.schedule_change';

    public function __construct(private readonly ScheduleAvailability $availability) {}

    /** The notice for this request now, or null when its appointment can still go ahead or it is closed or past. */
    public function notice(Reservation $reservation, ?CarbonInterface $now = null): ?string
    {
        $schedule = $reservation->schedule;
        if (! $schedule || ! in_array($reservation->status, ReservationStatus::occupyingStatuses(), true)) {
            return null;
        }
        $date = $this->availability->day($schedule->date);
        if ($date->lt($this->availability->today($now))) {
            return null;
        }
        if ($this->availability->closedDates($date, $date) !== []) {
            return $this->message($reservation, true);
        }

        return $schedule->is_active ? null : $this->message($reservation, false);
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
                $created = $reservation->user->notifications()->firstOrCreate(['event_key' => 'schedule-change:'.$reservation->id], [
                    'id' => (string) Str::uuid(), 'type' => self::TYPE,
                    'data' => ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name, 'category' => 'important_status',
                        'title' => $closed ? 'Office Closed on Your Appointment' : 'Appointment Session Not Available',
                        'message' => 'Request #'.$reservation->id.': '.$this->message($reservation, $closed)],
                    'read_at' => null,
                ])->wasRecentlyCreated;
                if ($created) {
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
            .' Please wait for instructions or cancel this request.';
    }
}
