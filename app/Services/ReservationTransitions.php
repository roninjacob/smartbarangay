<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The admin's normal status changes (ReservationStatus::allowedTransitions), each with its history row and notification. */
class ReservationTransitions
{
    public const CHECKIN_REQUIRED = 'Record check-in before marking this request Completed.';

    public function __construct(private readonly GeneratedReservationDocuments $certificates, private readonly ReservationPayments $payments,
        private readonly ReservationFollowups $followups, private readonly ReservationNotifications $notifications, private readonly QrTicketIssuer $tickets) {}

    /** Why a Ready for Pickup request cannot be released yet, or null. */
    public function releaseBlock(Reservation $reservation): ?string
    {
        return $this->payments->completionBlockReason($reservation)
            ?? ($this->certificates->checkedIn($reservation) ? null : self::CHECKIN_REQUIRED)
            ?? $this->certificates->completionBlock($reservation);
    }

    public function apply(User $admin, int $reservationId, ReservationStatus $next, string $expectedStatus, ?string $notes = null, ?string $residentMessage = null): void
    {
        DB::transaction(function () use ($admin, $reservationId, $next, $expectedStatus, $notes, $residentMessage) {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $locked = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($locked->status->value !== $expectedStatus) {
                $this->reject('This reservation has changed. Review the latest status before updating.');
            }
            if (! in_array($next, $locked->status->allowedTransitions(), true)) {
                $this->reject('This status transition is not allowed.');
            }
            if ($next === ReservationStatus::Completed && ($reason = $this->releaseBlock($locked))) {
                $this->reject($reason);
            }
            $previous = $locked->status;
            $changedAt = now();
            $locked->update(['status' => $next]);
            if ($next === ReservationStatus::Approved) {
                $this->tickets->issue($locked);
            }
            if ($next === ReservationStatus::Completed) {
                $ticket = $locked->qrTicket()->lockForUpdate()->first();
                if ($ticket && ! $ticket->isUsed()) {
                    // Server-controlled audit fields. The reservation lock also serializes completion replays.
                    $ticket->forceFill(['used_at' => $changedAt, 'used_by' => $admin->id])->save();
                }
            }
            $history = $locked->statusHistories()->create([
                'from_status' => $previous, 'to_status' => $next, 'changed_by' => $admin->id,
                'notes' => $notes, 'resident_message' => $next === ReservationStatus::Rejected ? $residentMessage : null, 'changed_at' => $changedAt,
            ]);
            if (in_array($next, [ReservationStatus::Completed, ReservationStatus::Rejected], true)) {
                $this->followups->closePendingCancellation($locked, $admin,
                    $next === ReservationStatus::Completed ? 'the request was completed' : 'the request was rejected');
            }
            if ($next === ReservationStatus::Rejected) {
                app(CertificatePrints::class)->void($locked, $admin, 'Request rejected');
            }
            $this->notifications->record($next->value, $locked, $history);
        });
    }

    /**
     * Marks printed certificates of one day Ready for Pickup. Requests that are not Approved any more are left alone.
     *
     * @param  list<int>  $reservationIds
     * @return int how many changed
     */
    public function markReady(User $admin, array $reservationIds): int
    {
        return DB::transaction(function () use ($admin, $reservationIds): int {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $approved = Reservation::whereKey($reservationIds)->where('status', ReservationStatus::Approved)
                ->whereHas('document', fn ($document) => $document->whereNotNull('printed_at'))->orderBy('id')->lockForUpdate()->pluck('id');
            $approved->each(fn (int $id) => $this->apply($admin, $id, ReservationStatus::ReadyForPickup, ReservationStatus::Approved->value, 'Certificate printed and signed'));

            return $approved->count();
        });
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
