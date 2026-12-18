<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CheckinLog;
use App\Models\Reservation;
use App\Models\ReservationCancellationRequest;
use App\Models\ReservationPayment;
use App\Models\ReservationStatusHistory;
use App\Models\User;
use App\Support\PickupWording;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Malinaw na policy ng notifications ng requests: in-app notifications, at email para sa mga resulta na hindi dapat
 * makaligtaan ng resident. Hindi tinatawag mula sa model observers o sa pagbasa lang.
 */
class ReservationNotifications
{
    public const TYPES = [
        'submitted' => ['request_submitted', 'confirmation', 'Request Submitted'],
        'under_review' => ['request_under_review', 'status_update', 'Request Under Review'],
        'approved' => ['request_approved', 'success', 'Request Approved'],
        'ready_for_pickup' => ['ready_for_pickup', 'action_required', 'Ready for Pickup'],
        'payment' => ['payment_recorded', 'payment', 'Payment Recorded'],
        'completed' => ['request_completed', 'completion', 'Request Completed'],
        'rejected' => ['request_rejected', 'important_status', 'Request Rejected'],
        'cancelled' => ['request_cancelled', 'confirmation', 'Request Cancelled'],
    ];

    public const RESIDENT_CHECKED_IN = 'resident.checked_in';

    public const RESIDENT_REOPENED = 'resident.request_reopened';

    public const RESIDENT_RETURNED = 'resident.request_returned';

    public const RESIDENT_CORRECTED = 'resident.details_corrected';

    public const RESIDENT_PAYMENT_VOIDED = 'resident.payment_voided';

    public const ADMIN_CORRECTED = 'admin.request_corrected';

    /** Notices sa resident tungkol sa progreso ng isang request; pinapalitan ng mas bago ang hindi pa nakikita. */
    private const PROGRESS = ['resident.ready_for_pickup', self::RESIDENT_REOPENED, self::RESIDENT_RETURNED, 'resident.request_rejected', 'resident.request_cancelled', 'resident.cancellation_review'];

    /** Notices tungkol sa pagbisita na hindi na mangyayari kapag tapos na ang request. */
    private const VISIT = [ScheduleChangeNotices::TYPE, PickupPlans::DAY_CLOSED_TYPE, PickupPlans::DAY_SET_TYPE, ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER];

    public function __construct(private readonly NotificationStore $store, private readonly ResidentEmails $emails) {}

    /** Mga notification type na para sa role ng user. */
    public static function typesFor(User $user): array
    {
        return $user->role === UserRole::Admin
            ? ['admin.new_reservation', 'admin.resident_cancelled', 'admin.cancellation_requested', PickupPlans::ADMIN_TYPE, self::ADMIN_CORRECTED]
            : [...array_map(fn ($definition) => 'resident.'.$definition[0], array_values(self::TYPES)), 'resident.cancellation_review', self::RESIDENT_CHECKED_IN, self::RESIDENT_REOPENED, self::RESIDENT_RETURNED, self::RESIDENT_CORRECTED, self::RESIDENT_PAYMENT_VOIDED, PickupPlans::DAY_CLOSED_TYPE, PickupPlans::DAY_SET_TYPE,
                ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER, ScheduledNotifications::RESIDENT_PICKUP_REMINDER, ScheduleChangeNotices::TYPE];
    }

    /** Gumagawa ng notifications (at email kung kailangan) para sa isang event ng request. */
    public function record(string $event, Reservation $reservation, ?Model $source = null): void
    {
        if (! isset(self::TYPES[$event])) {
            return; // Walang notification ang hindi kilalang events.
        }
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Notifications must share the authoritative business transaction.');
        }
        $validSource = match ($event) {
            'submitted' => $reservation->exists && $reservation->status->value === 'pending',
            'payment' => $source instanceof ReservationPayment && $source->exists && $source->reservation_id === $reservation->id,
            default => $source instanceof ReservationStatusHistory && $source->exists
                && $source->reservation_id === $reservation->id && $source->to_status->value === $event,
        };
        if (! $validSource) {
            throw new LogicException('Notification source must match the persisted business event.');
        }
        $reservation->loadMissing(['user', 'service']);
        $service = $reservation->service->name;
        $resident = $reservation->submitted_name;
        $request = $service.' request #'.$reservation->id;
        // "Mark as missed" ng office: nakikilala lang sa naka-save na history row (parehong type at key, ibang
        // wording).
        $missed = $event === 'cancelled' && $source->notes === ReservationFollowups::MISSED
            && $source->from_status === ReservationStatus::ReadyForPickup && $reservation->attendanceReview()->exists();
        // "Cancel by office": parehong paraan ng pagkilala. Pending pa ang approved na request ng resident habang
        // kina-cancel, kaya hindi ito tumutugma.
        $officeCancelled = $event === 'cancelled' && ! $missed && $source->notes === ReservationFollowups::OFFICE_CANCELLED
            && in_array($source->from_status, [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)
            && is_string($source->resident_message) && ! $reservation->cancellationRequests()->pending()->exists();
        $closed = $event === 'cancelled' && $source->notes === ReservationFollowups::CLOSED_WITHOUT_RELEASE
            && $source->from_status === ReservationStatus::ReadyForPickup;
        $message = $closed ? 'Your '.$request.' was closed by the barangay office and the document was not released. Reason: '.$source->resident_message
                .($reservation->payment()->exists() ? ' Your payment record is kept; please ask the office about it.' : ' You can submit a new request if you still need it.')
            : ($missed ? 'Your '.$request.' was cancelled because the pickup appointment was missed. You can submit a new request if you still need it.'
            : ($officeCancelled ? 'Your '.$request.' was cancelled by the barangay office. Reason: '.$source->resident_message.' You can submit a new request if you still need it.' : match ($event) {
                'submitted' => 'Your '.$request.' was submitted successfully. You can track its progress from My Reservations.',
                'under_review' => 'Your '.$request.' is now being reviewed.',
                'approved' => 'Your '.$request.' is approved. Your document is being prepared.',
                'ready_for_pickup' => str_replace('Your request', 'Your '.$request, PickupWording::ready($reservation)),
                'payment' => 'Your payment of ₱'.$source->amount.' for request #'.$reservation->id.' has been recorded.',
                'completed' => 'Your '.$request.' has been completed.',
                'rejected' => 'Your '.$request.' was not approved.'.(filled($source->resident_message) ? ' Reason: '.$source->resident_message : ' Open your request for the available details.'),
                'cancelled' => 'Your '.$request.' was cancelled successfully.',
            }));
        $key = match ($event) {
            'submitted' => 'submission:'.$reservation->id,
            'payment' => 'payment:'.$source->id,
            default => 'status:'.$source->id,
        };
        [$type, $category, $title] = self::TYPES[$event];
        $context = ['reservation_id' => $reservation->id, 'service_label' => $service];
        // May tinapos ang office na hinihintay ng resident: lalabas ito bilang pop-up nang isang beses. Hindi kasama
        // ang sariling cancel ng resident.
        $ended = $closed || $missed || $officeCancelled || $event === 'rejected';
        $approvedCancellation = $event === 'cancelled' && ! $ended && $source->changed_by !== $reservation->user_id;
        $created = $this->store->put($reservation->user, $key, 'resident.'.$type, $category, $title, $message, $context,
            important: $ended || $approvedCancellation || $event === 'ready_for_pickup');
        if ($created) {
            // Hindi na kailangan ng tanong o notice tungkol sa pagbisita ang tapos na request.
            $finished = in_array($event, ['completed', 'rejected', 'cancelled'], true);
            $this->store->supersede($reservation->user, $finished ? [...self::PROGRESS, ...self::VISIT] : self::PROGRESS, $key, $reservation->id);
            match (true) {
                $event === 'ready_for_pickup' => $this->emails->readyForPickup($reservation),
                $event === 'completed' => $this->emails->completed($reservation),
                $event === 'rejected' => $this->emails->requestEnded($reservation, 'not approved', $source->resident_message),
                $closed => $this->emails->requestEnded($reservation, 'closed without release', $source->resident_message),
                $missed => $this->emails->requestEnded($reservation, 'cancelled as a missed appointment', null),
                $officeCancelled => $this->emails->requestEnded($reservation, 'cancelled by the barangay office', $source->resident_message),
                $approvedCancellation => $this->emails->requestEnded($reservation, 'cancelled as you asked', $source->resident_message),
                default => null,
            };
        }
        if (in_array($event, ['submitted', 'cancelled'], true)) {
            $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, $key, $event === 'submitted' ? 'admin.new_reservation' : 'admin.resident_cancelled',
                $event === 'submitted' ? 'action_required' : 'operational_update',
                $event === 'submitted' ? 'New Reservation' : 'Reservation Cancelled',
                $event === 'submitted' ? 'A new '.$request.' was submitted by '.$resident.' and is waiting for review.'
                    : ($closed ? $request.' was closed without release.' : ($missed ? $request.' was cancelled as a missed appointment.'
                        : ($officeCancelled ? $request.' was cancelled by the office.' : $resident.' cancelled '.$request.'.'))),
                [...$context, 'resident_label' => $resident]));
        }
    }

    /**
     * Isinara ng office ang araw at kina-cancel ang appointments: isang notice at isang email sa resident kahit ilan
     * ang natapos. Walang notification ang admins; nasa activity log ang closure.
     *
     * @param  Collection<int, Reservation>  $reservations  cancelled requests of one resident, soonest first
     * @param  array<string, string>  $reasons  Y-m-d => why the office is closed
     */
    public function closedDay(Collection $reservations, array $reasons): bool
    {
        if (DB::transactionLevel() < 1 || $reservations->contains(fn (Reservation $reservation) => $reservation->status !== ReservationStatus::Cancelled)) {
            throw new LogicException('Closed-day notifications require their authoritative transaction.');
        }
        $first = $reservations->first();
        $reason = rtrim($reservations->map(fn (Reservation $reservation) => $reasons[$reservation->schedule->date->toDateString()])->unique()->implode('; '), ' .');
        $subject = $reservations->count() === 1 ? 'Your appointment on '.$first->schedule->date->format('F j, Y').' was'
            : 'Your '.$reservations->count().' appointments ('.$reservations->map(fn (Reservation $reservation) => $reservation->service->name.' on '.$reservation->schedule->date->format('M j, Y'))->implode('; ').') were';
        $message = $subject.' cancelled because the barangay office is closed ('.$reason.'). Please book again.';
        $key = 'closed-day:'.$first->id;
        $created = $this->store->put($first->user, $key, 'resident.request_cancelled', 'important_status', 'Appointment Cancelled', $message, [
            'reservation_id' => $first->id, 'service_label' => $first->service->name, 'reservation_ids' => $reservations->pluck('id')->all(),
            'book_again' => $reservations->map(fn (Reservation $reservation) => ['id' => $reservation->id, 'service' => $reservation->service->name])->all(),
        ], important: true);
        if ($created) {
            foreach ($reservations as $reservation) {
                $this->store->supersede($first->user, [...self::PROGRESS, ...self::VISIT], $key, $reservation->id);
            }
            $this->emails->closedDay($reservations, $message);
        }

        return $created;
    }

    /** Binawi ng office ang pagtapos. Makukuha na ang ready na document; ang iba ay itutuloy kung saan sila huminto. */
    public function reopened(Reservation $reservation, ReservationStatusHistory $history): void
    {
        if (DB::transactionLevel() < 1 || $history->reservation_id !== $reservation->id || $history->to_status !== $reservation->status) {
            throw new LogicException('Reopen notifications require their authoritative transaction.');
        }
        $key = 'status:'.$history->id;
        $created = $this->store->put($reservation->user, $key, self::RESIDENT_REOPENED, 'action_required', 'Request Reopened',
            PickupWording::reopened($reservation).' ('.$reservation->service->name.' request #'.$reservation->id.').',
            ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name], important: true);
        if ($created) {
            $this->store->supersede($reservation->user, self::PROGRESS, $key, $reservation->id);
            $this->emails->reopened($reservation);
        }
    }

    /** Naghihintay ang request sa resident: isang pop-up at isang email na may message ng office. */
    public function returnedForCorrection(Reservation $reservation, ReservationStatusHistory $history): void
    {
        if (DB::transactionLevel() < 1 || $history->reservation_id !== $reservation->id || ! $reservation->needsCorrection()) {
            throw new LogicException('Return notifications require their authoritative transaction.');
        }
        $key = 'status:'.$history->id;
        $created = $this->store->put($reservation->user, $key, self::RESIDENT_RETURNED, 'action_required', 'Please Correct Your Request',
            'The office needs a correction in your '.$reservation->service->name.' request #'.$reservation->id.'. Your schedule is kept.',
            [...$this->context($reservation), 'office_message' => $history->resident_message], important: true);
        if ($created) {
            $this->store->supersede($reservation->user, self::PROGRESS, $key, $reservation->id);
            $this->emails->returnedForCorrection($reservation, $history->resident_message);
        }
    }

    /** Nag-save ang resident ng pagtatama o palit habang Pending ang request. */
    public function correctedByResident(Reservation $reservation, AuditLog $log): void
    {
        $this->store->supersede($reservation->user, [self::RESIDENT_RETURNED], reservationId: $reservation->id);
        $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, 'request-edited:'.$log->id, self::ADMIN_CORRECTED, 'action_required', 'Request Corrected',
            $reservation->submitted_name.' updated '.$reservation->service->name.' request #'.$reservation->id.'. It is ready for your review.',
            [...$this->context($reservation), 'resident_label' => $reservation->submitted_name]));
    }

    /**
     * Inayos ng office ang naka-save na details o pinalitan ang na-release na certificate. Pangalan lang ng fields ang
     * sinasabi.
     *
     * @param  list<string>  $fields
     */
    public function detailsCorrected(Reservation $reservation, AuditLog $log, array $fields): void
    {
        $request = $reservation->service->name.' request #'.$reservation->id;
        $released = $reservation->status === ReservationStatus::Completed;
        $message = ($fields === [] ? 'The office prepared a new copy of your '.$request.'.' : 'The office corrected your '.$request.' ('.implode(', ', $fields).').')
            .($released ? ' The earlier copy is no longer valid. Please bring it to the barangay hall and get the new one. It is free.' : ' There is no new fee.');
        $created = $this->store->put($reservation->user, 'details-corrected:'.$log->id, self::RESIDENT_CORRECTED, $released ? 'action_required' : 'status_update',
            $released ? 'New Copy of Your Document' : 'Request Details Corrected', $message, $this->context($reservation), important: $released);
        if ($created) {
            $this->emails->detailsCorrected($reservation, $message, $released);
        }
    }

    /**
     * Nai-record nang mali ang bayad. May notice ang resident tungkol dito, kaya sinasabihan siyang hindi na ito
     * bilang.
     */
    public function paymentVoided(Reservation $reservation, ReservationPayment $payment): void
    {
        $this->store->put($reservation->user, 'payment-voided:'.$payment->id, self::RESIDENT_PAYMENT_VOIDED, 'payment', 'Payment Record Corrected',
            'The payment of ₱'.$payment->amount.' for request #'.$reservation->id.' was recorded by mistake and no longer counts. Questions? Please ask the barangay office.',
            $this->context($reservation));
    }

    private function context(Reservation $reservation): array
    {
        return ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name];
    }

    /** Nai-record ng office ang pagdating. Kinukumpirma sa resident na nagsimula na ang pagbisita. */
    public function checkedIn(Reservation $reservation, CheckinLog $arrival): void
    {
        if (DB::transactionLevel() < 1 || $arrival->reservation_id !== $reservation->id) {
            throw new LogicException('Check-in notifications require their authoritative transaction.');
        }
        $this->store->put($reservation->user, 'checkin:'.$arrival->id, self::RESIDENT_CHECKED_IN, 'confirmation', 'You Are Checked In',
            'Your arrival for '.$reservation->service->name.' request #'.$reservation->id.' was recorded at '
                .$arrival->verified_at->timezone('Asia/Manila')->format('g:i A').'. Please wait for the office to finish your document.',
            ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name]);
    }

    /** Notification sa resident tungkol sa decision sa cancellation request niya. */
    public function cancellationReview(Reservation $reservation, ReservationCancellationRequest $request): void
    {
        if (DB::transactionLevel() < 1 || $request->reservation_id !== $reservation->id) {
            throw new LogicException('Cancellation notifications require their authoritative transaction.');
        }
        $context = ['reservation_id' => $reservation->id, 'service_label' => $reservation->service->name];
        $key = 'cancellation:'.$request->id.':'.$request->status;
        if ($request->status === 'pending') {
            $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, $key, 'admin.cancellation_requested', 'action_required', 'Cancellation Requested',
                'A Resident requested cancellation of request #'.$reservation->id.'. Review its current preparation, payment and arrival details.', $context));
        }
        if ($request->status === ReservationFollowups::REQUEST_WITHDRAWN) {
            // Ang resident ang gumawa nito at nakikita niya sa page; hindi na naghihintay ng decision ang office.
            $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, $key, 'admin.cancellation_requested', 'operational_update', 'Cancellation Withdrawn',
                'The Resident withdrew the cancellation of request #'.$reservation->id.'. It continues as before.', $context));

            return;
        }
        $message = $request->status === 'pending' ? 'Your cancellation request is awaiting office review. The reservation is not cancelled yet.'
            : 'The office '.$request->status.' your cancellation request.'.(filled($request->decision_message) ? ' Reason: '.$request->decision_message : ' Open Reservation Details for the explanation.');
        $this->store->put($reservation->user, $key, 'resident.cancellation_review', 'status_update', 'Cancellation Review', $message, $context,
            important: $request->status !== 'pending');
    }
}
