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
 * "Will you come?" Kinukumpirma ng resident ang appointment o sinasabing hindi siya makakapunta, tapos puwedeng pumili
 * ng ibang araw. Note lang lahat ng ito para makapagplano ang office ng printing: walang kina-cancel na request at
 * walang ginagalaw na session.
 */
class PickupPlans
{
    public const ADMIN_TYPE = 'admin.pickup_plan';

    /** Ang office ang nag-set ng araw, halimbawa pagkatapos tumawag. */
    public const DAY_SET_TYPE = 'resident.pickup_day_set';

    public const DAY_CLOSED_TYPE = 'resident.pickup_day_closed';

    /** Hanggang ganito karaming araw lang pagkatapos ng araw na hindi makakapunta ang ibang araw. */
    public const DAYS = 14;

    public const CLOSED = 'This can no longer be changed here. Please message the office.';

    public function __construct(private readonly ScheduleAvailability $availability, private readonly NotificationStore $store,
        private readonly ResidentEmails $emails, private readonly ActivityRecorder $activity) {}

    /** Puwedeng sumagot hanggang magsara ang booking ng session. */
    public function answersUntil(Reservation $reservation): CarbonImmutable
    {
        $appointment = $reservation->appointment;

        return BarangaySetting::sameDayBooking()->closesAt($appointment->date->toDateString(), $appointment->start_time, $appointment->end_time);
    }

    /**
     * Puwede pang sumagot ang resident. Confirmed na ang booking na ginawa sa loob ng 24 oras, kaya hindi na
     * tinatanong.
     */
    public function canAnswer(Reservation $reservation): bool
    {
        return $this->isExpected($reservation) && ! $reservation->hasOtherPickupDay() && ! $reservation->isRecentBooking()
            && $this->answersUntil($reservation)->gt($this->availability->now());
    }

    /** Isang beses lang puwedeng pumili ng ibang araw; ulit lang kapag isinara ng office ang napiling araw. */
    public function canChooseDay(Reservation $reservation): bool
    {
        return match ($reservation->pickup_response) {
            PickupResponse::DayClosed => $this->isExpected($reservation),
            PickupResponse::CannotAttend => $this->canAnswer($reservation),
            default => false,
        };
    }

    /**
     * Mga araw na bukas ang office pagkatapos ng araw na hindi makakapunta ang resident. @return list<CarbonImmutable>
     */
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

    /** Sine-save ang sagot ng resident kung darating siya. */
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

    /** Sine-save ang ibang araw na pinili ng resident. */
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
            $this->save($reservation, $resident, $date);
            $this->tellAdmins($reservation, 'day:'.$date, 'Pickup Day Changed', $reservation->submitted_name.' will pick up '.$this->request($reservation).' on '
                .$reservation->expected_date->format('F j, Y').' (changed from '.$before->format('F j, Y').').');
        });
    }

    /** Kung bakit hindi ma-set ng office ang pickup day, o null. */
    public function officeBlock(Reservation $reservation): ?string
    {
        return $this->isExpected($reservation) ? null : 'A pickup day can be set only while the request is Approved or Ready for Pickup, before check-in.';
    }

    /**
     * Mga bukas na araw na puwedeng i-set ng office: mula ngayon hanggang dalawang linggo pagkatapos ng appointment.
     *
     * @return list<CarbonImmutable>
     */
    public function officeDays(Reservation $reservation, bool $lock = false): array
    {
        $now = $this->availability->now();
        $today = $this->availability->today();
        $to = CarbonImmutable::parse($reservation->appointment->date->toDateString(), 'Asia/Manila')->max($today)->addDays(self::DAYS);
        $closed = $this->availability->closedDates($today, $to, $lock);
        $current = $this->isExpected($reservation) ? $reservation->expected_date->toDateString() : null;

        return Schedule::active()->betweenDates($today->toDateString(), $to->toDateString())->orderBy('date')->get(['id', 'date', 'start_time', 'end_time'])
            ->reject(fn (Schedule $session) => $session->endedBy($now))->map(fn (Schedule $session) => $session->date->toDateString())->unique()
            ->reject(fn (string $date) => isset($closed[$date]) || $date === $current)
            ->map(fn (string $date) => CarbonImmutable::parse($date, 'Asia/Manila'))->values()->all();
    }

    /** Sine-set ng office ang pickup day at sinasabihan ang resident. */
    public function setDay(User $admin, int $reservationId, string $date): void
    {
        DB::transaction(function () use ($admin, $reservationId, $date): void {
            $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($block = $this->officeBlock($reservation)) {
                $this->reject($block);
            }
            $this->moveTo($reservation, $admin, $date);
            $day = $reservation->expected_date->format('F j, Y');
            if ($this->store->put($reservation->user, 'pickup-day-set:'.$reservation->id.':'.$reservation->pickup_changed_at->getTimestamp().':'.$date, self::DAY_SET_TYPE, 'important_status', 'Pickup Day Set',
                'The office will expect you on '.$day.' for '.$this->request($reservation).'. Come during office hours with your QR ticket and a valid ID.',
                $this->context($reservation), important: true)) {
                $this->emails->pickupDaySet($reservation);
            }
        });
    }

    /** Chine-check at sine-save ang araw ng office sa transaction ng tumawag; ang tumawag ang magsasabi sa resident. */
    public function moveTo(Reservation $reservation, User $admin, string $date): void
    {
        if (! collect($this->officeDays($reservation, lock: true))->contains(fn (CarbonImmutable $day) => $day->toDateString() === $date)) {
            $this->reject('The office is not open on that day. Please choose another date.');
        }
        $this->save($reservation, $admin, $date);
    }

    private function save(Reservation $reservation, User $actor, string $date): void
    {
        $before = $reservation->expected_date;
        // Kapag ibinalik sa booked na araw, wala nang ibang araw at doon na inaasahan ang resident.
        $booked = $date === $reservation->appointment->date->toDateString();
        $reservation->forceFill(['pickup_date' => $booked ? null : $date, 'pickup_response' => $booked ? PickupResponse::Confirmed : PickupResponse::CannotAttend,
            'pickup_responded_at' => now('UTC'), 'pickup_changed_at' => now('UTC')])->save();
        $this->seen($reservation);
        $this->activity->record(ActivityEvents::PICKUP_DAY_CHANGED, $actor->id, $reservation->id,
            ['pickup_day' => $before->toDateString()], ['pickup_day' => $date]);
    }

    /** Isinara ng office ang araw na pinili ng residents para kumuha: sinasabihan sila at puwedeng pumili ulit. */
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

    /** Hinihintay ang pagbisita: approved o ready, at wala pa sa office ang resident. */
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

    /** Nasagot na ang tanong, kaya hindi na lalabas ulit ang pop-up. */
    private function seen(Reservation $reservation): void
    {
        $this->store->supersede($reservation->user, [ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER, self::DAY_CLOSED_TYPE, self::DAY_SET_TYPE], reservationId: $reservation->id);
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
