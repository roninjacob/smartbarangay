<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\User;
use App\Support\ActivityEvents;
use App\Support\ServiceFee;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationPayments
{
    public const CHECKIN_REQUIRED = 'Check in the resident first. Payment is recorded after arrival.';

    /** Payment eligibility only; transitions must check this on a fresh, locked reservation. */
    public function completionBlockReason(Reservation $reservation): ?string
    {
        return match ($this->status($reservation)) {
            PaymentStatus::Unpaid => 'Payment must be recorded before this paid reservation can be completed.',
            PaymentStatus::IntegrityIssue => 'This reservation cannot be completed because of a payment integrity issue. Review the recorded payment with the administrator.',
            PaymentStatus::Paid, PaymentStatus::NoPaymentRequired, PaymentStatus::FeeNotRecorded => null,
        };
    }

    public function status(Reservation $reservation): PaymentStatus
    {
        $reservation->loadMissing('payment');
        $fee = $reservation->fee_snapshot;
        if ($reservation->payment) {
            return $reservation->payment->matchesFee($fee) ? PaymentStatus::Paid : PaymentStatus::IntegrityIssue;
        }
        if ($fee === null) {
            return PaymentStatus::FeeNotRecorded;
        }
        if (! preg_match(ServiceFee::PATTERN, $fee)) {
            return PaymentStatus::IntegrityIssue;
        }

        return $fee === '0.00' ? PaymentStatus::NoPaymentRequired : PaymentStatus::Unpaid;
    }

    /** Why a recorded payment cannot be voided, or null. Voiding fixes a wrong record; it is not a refund. */
    public function voidBlock(Reservation $reservation): ?string
    {
        return match (true) {
            ! $reservation->payment()->exists() => 'There is no recorded payment to void.',
            in_array($reservation->status, [ReservationStatus::ReadyForPickup, ReservationStatus::Cancelled], true) => null,
            default => 'The document was already released, so its payment stays on record.',
        };
    }

    /**
     * The payment was recorded by mistake (wrong request, or no money was received). Its record is kept and marked void, so
     * it is in no total, and the correct payment can be recorded. $paymentId is the payment the admin was looking at.
     */
    public function void(User $admin, int $reservationId, int $paymentId, string $reason): void
    {
        DB::transaction(function () use ($admin, $reservationId, $paymentId, $reason): void {
            $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($block = $this->voidBlock($reservation)) {
                throw ValidationException::withMessages(['void_payment' => $block]);
            }
            $payment = $reservation->payment()->lockForUpdate()->firstOrFail();
            if ($payment->id !== $paymentId) {
                throw ValidationException::withMessages(['void_payment' => 'This payment was already changed. Reload the request.']);
            }
            $payment->forceFill(['voided_at' => now('UTC'), 'voided_by' => $admin->id, 'void_reason' => $reason])->save();
            $reservation->unsetRelation('payment');
            app(ActivityRecorder::class)->record(ActivityEvents::PAYMENT_VOIDED, $admin->id, $reservation->id, ['amount' => $payment->amount], ['reason' => $reason]);
            app(ReservationNotifications::class)->paymentVoided($reservation, $payment);
        });
    }

    public function record(Reservation $reservation, User $admin): ReservationPayment
    {
        abort_unless($admin->role === UserRole::Admin && $admin->is_active && $admin->hasVerifiedEmail(), 403);
        try {
            return DB::transaction(function () use ($reservation, $admin) {
                $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
                $locked = Reservation::lockForUpdate()->findOrFail($reservation->id);
                $status = $this->status($locked);
                if ($locked->payment) {
                    throw ValidationException::withMessages(['payment' => 'A payment already exists for this reservation. It cannot be overwritten. Review the recorded payment.']);
                }
                if ($locked->status !== ReservationStatus::ReadyForPickup || $status !== PaymentStatus::Unpaid) {
                    throw ValidationException::withMessages(['payment' => 'Payment can only be recorded for a Ready for Pickup reservation with a known positive fee.']);
                }
                if (! app(GeneratedReservationDocuments::class)->checkedIn($locked)) {
                    throw ValidationException::withMessages(['payment' => self::CHECKIN_REQUIRED]);
                }
                $payment = new ReservationPayment;
                $payment->forceFill(['reservation_id' => $locked->id, 'amount' => $locked->fee_snapshot,
                    'paid_at' => now('UTC'), 'recorded_by' => $admin->id])->save();
                app(ReservationNotifications::class)->record('payment', $locked, $payment);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['payment' => 'A payment already exists for this reservation. Reload the reservation details.']);
        }
    }
}
