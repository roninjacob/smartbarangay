<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Dito ginagawa ang normal na pagpapalit ng status ni admin, kasama ang history at notification ng bawat palit. */
class ReservationTransitions
{
    public const CHECKIN_REQUIRED = 'Record check-in before marking this request Completed.';

    public function __construct(private readonly GeneratedReservationDocuments $certificates, private readonly ReservationPayments $payments,
        private readonly ReservationFollowups $followups, private readonly ReservationNotifications $notifications, private readonly QrTicketIssuer $tickets) {}

    /** Sinasabi kung bakit hindi pa mare-release ang Ready for Pickup na request; null kapag puwede na. */
    public function releaseBlock(Reservation $reservation): ?string
    {
        return $this->payments->completionBlockReason($reservation)
            ?? ($this->certificates->checkedIn($reservation) ? null : self::CHECKIN_REQUIRED)
            ?? $this->certificates->completionBlock($reservation);
    }

    /**
     * Pinapalitan ang status ng isang request. Naka-lock ang row at sabay sa iisang transaction ang history at
     * notification.
     */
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
                    // Server ang naglalagay ng audit fields. Dahil naka-lock ang reservation, hindi madodoble ang
                    // pag-complete.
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
     * Ginagawang Ready for Pickup ang mga na-print na certificate ng isang araw. Nilalaktawan ang hindi na Approved.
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
