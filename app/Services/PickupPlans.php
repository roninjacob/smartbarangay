<?php

namespace App\Services;

use App\Enums\PickupResponse;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use App\Support\ActivityEvents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Will you come?" The resident confirms the appointment or says they can't make it, and may then name one other day.
 * All of it is a note that helps the office plan its printing: nothing here cancels a request or touches a session.
 */
class PickupPlans
{
    public const ADMIN_TYPE = 'admin.pickup_plan';

    public const DAY_CLOSED_TYPE = 'resident.pickup_day_closed';

    /** The other day can be at most this many days after the day the resident cannot come. */
    public const DAYS = 14;

    public const CLOSED = 'This can no longer be changed here. Please message the office.';

    public function __construct(private readonly ScheduleAvailability $availability, private readonly NotificationStore $store,
        private readonly ResidentEmails $emails, private readonly ActivityRecorder $activity) {}

    /** Answers are open until booking for the session closes. */
    public function answersUntil(Reservation $reservation): CarbonImmutable
    {
        $appointment = $reservation->appointment;

        return BarangaySetting::sameDayBooking()->closesAt($appointment->date->toDateString(), $appointment->start_time, $appointment->end_time);
    }

    /** The resident may still say whether they will come. A booking made within 24 hours counts as confirmed, so it is not asked. */
    public function canAnswer(Reservation $reservation): bool
    {
        return $this->isExpected($reservation) && ! $reservation->hasOtherPickupDay() && ! $reservation->isRecentBooking()
            && $this->answersUntil($reservation)->gt($this->availability->now());
    }

    /** Another day can be chosen once; again only when the office closed the chosen day. */
    public function canChooseDay(Reservation $reservation): bool
    {
        return match ($reservation->pickup_response) {
            PickupResponse::DayClosed => $this->isExpected($reservation),
            PickupResponse::CannotAttend => $this->canAnswer($reservation),
            default => false,
        };
    }

    /** Days the office is open after the day the resident cannot come. @return list<CarbonImmutable> */
    public function days(Reservation $reservation, bool $lock = false): array
    {
        $today = $this->availability->today();
        $missed = $reservation->expected_date;
        $from = $missed->max($today)->addDay();
        $to = $missed->max($today)->addDays(self::DAYS);
        $closed = $this->availability->closedDates($from, $to, $lock);

        return Schedule::active()->betweenDates($from->toDateString(), $to->toDateString())->orderBy('date')->get(['id', 'date'])
            ->map(fn (Schedule $session) => $session->date->toDateString())->unique()->reject(fn (string $date) => isset($closed[$date]))
            ->map(fn (string $date) => CarbonImmutable::parse($date, 'Asia/Manila'))->values()->all();
    }

    public function answer(User $resident, int $reservationId, bool $coming): void
    {
        DB::transaction(function () use ($resident, $reservationId, $coming): void {
            $reservation = $this->lock($resident, $reservationId);
            if (! $this->canAnswer($reservation)) {
                $this->reject(self::CLOSED);
            }
            $this->seen($reservation);
            $response = $coming ? PickupResponse::Confirmed : PickupResponse::CannotAttend;
            if ($reservation->pickup_response === $response) {
                return;
            }
            $reservation->forceFill(['pickup_response' => $response, 'pickup_responded_at' => now('UTC')])->save();
            if (! $coming) {
                $this->tellAdmins($reservation, 'cannot', 'Resident Can\'t Make It',
                    $reservation->submitted_name.' can\'t come on '.$reservation->expected_date->format('F j, Y').' for '.$this->request($reservation).'. The request is not cancelled.');
            }
        });
    }

    public function chooseDay(User $resident, int $reservationId, string $date): void
    {
        DB::transaction(function () use ($resident, $reservationId, $date): void {
            app(AccountEligibility::class)->lock($resident, UserRole::Resident);
            $days = $this->days($resident->reservations()->findOrFail($reservationId), lock: true);
            $reservation = $this->lock($resident, $reservationId);
            if (! $this->canChooseDay($reservation)) {
                $this->reject(self::CLOSED);
            }
            if (! collect($days)->contains(fn (CarbonImmutable $day) => $day->toDateString() === $date)) {
                $this->reject('The office is not open on that day. Please choose another date.');
            }
            $before = $reservation->expected_date;
            $reservation->forceFill(['pickup_date' => $date, 'pickup_response' => PickupResponse::CannotAttend,
                'pickup_responded_at' => now('UTC'), 'pickup_changed_at' => now('UTC')])->save();
            $this->seen($reservation);
            $this->activity->record(ActivityEvents::PICKUP_DAY_CHANGED, $resident->id, $reservation->id,
                ['pickup_day' => $before->toDateString()], ['pickup_day' => $date]);
            $this->tellAdmins($reservation, 'day:'.$date, 'Pickup Day Changed', $reservation->submitted_name.' will pick up '.$this->request($reservation).' on '
                .$reservation->expected_date->format('F j, Y').' (changed from '.$before->format('F j, Y').').');
        });
    }

    /** The office closed a day that residents had chosen for their pickup: they are told and may choose again. */
    public function closeChosenDays(): void
    {
        $affected = Reservation::otherPickupDayFrom($this->availability->today())->with(['user', 'service', 'schedule'])->orderBy('id')->lockForUpdate()->get();
        if ($affected->isEmpty()) {
            return;
        }
        $closed = $this->availability->closedDates($affected->min('pickup_date'), $affected->max('pickup_date'));
        foreach ($affected->filter(fn (Reservation $reservation) => isset($closed[$reservation->pickup_date->toDateString()])) as $reservation) {
            $reservation->forceFill(['pickup_response' => PickupResponse::DayClosed])->save();
            $day = $reservation->expected_date->format('F j, Y');
            $created = $this->store->put($reservation->user, 'pickup-day-closed:'.$reservation->id.':'.$reservation->pickup_date->toDateString(), self::DAY_CLOSED_TYPE, 'important_status',
                'Choose Another Pickup Day', 'The barangay office is closed on '.$day.', the day you chose for '.$this->request($reservation).'. Please choose another day.',
                $this->context($reservation), important: true);
            if ($created) {
                $this->emails->pickupDayClosed($reservation);
            }
        }
    }

    /** Waiting for the visit: approved or ready, and the resident is not at the office yet. */
    private function isExpected(Reservation $reservation): bool
    {
        return in_array($reservation->status, [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)
            && ($reservation->relationLoaded('arrival') ? $reservation->arrival === null : ! $reservation->arrival()->exists());
    }

    private function lock(User $resident, int $reservationId): Reservation
    {
        app(AccountEligibility::class)->lock($resident, UserRole::Resident);

        return $resident->reservations()->lockForUpdate()->findOrFail($reservationId);
    }

    /** The question is answered, so its pop-up does not open again. */
    private function seen(Reservation $reservation): void
    {
        $this->store->supersede($reservation->user, [ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER, self::DAY_CLOSED_TYPE], reservationId: $reservation->id);
    }

    private function tellAdmins(Reservation $reservation, string $key, string $title, string $message): void
    {
        $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, 'pickup-plan:'.$reservation->id.':'.$key, self::ADMIN_TYPE,
            'operational_update', $title, $message, $this->context($reservation)));
    }

    private function request(Reservation $reservation): string
    {
        return $reservation->service->name.' request #'.$reservation->id;
    }

    private function context(Reservation $reservation): array
    {
        return ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['pickup' => $message]);
    }
}
