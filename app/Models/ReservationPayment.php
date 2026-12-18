<?php

namespace App\Models;

use App\Support\ServiceFee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Record ng bayad sa office para sa isang request. */
class ReservationPayment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            // Ang pag-void lang ang puwedeng baguhin, at isang beses lang. Hindi nagbabago ang halaga, oras at
            // nag-record.
            if ($payment->getOriginal('voided_at') !== null || $payment->voided_at === null
                || array_diff(array_keys($payment->getDirty()), ['voided_at', 'voided_by', 'void_reason', 'updated_at']) !== []) {
                throw new LogicException('Recorded payments cannot be edited.');
            }
        });
        static::deleting(fn () => throw new LogicException('Recorded payments cannot be deleted.'));
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Query: mga bayad na binibilang. Ang void ay nai-record nang mali: naka-record pa rin pero hindi kasama sa total.
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('reservation_payments.voided_at');
    }

    public function matchesFee(?string $fee): bool
    {
        return $fee !== null && $fee !== '0.00' && preg_match(ServiceFee::PATTERN, $fee)
            && $this->amount === $fee && $this->paid_at !== null;
    }

    public function scopeConsistent(Builder $query): Builder
    {
        return $query->valid()->whereHas('reservation', fn (Builder $reservation) => $reservation
            ->where('fee_snapshot', '>', 0)->whereColumn('reservations.fee_snapshot', 'reservation_payments.amount'));
    }

    /** Query: kabaligtaran ng consistent(): mga bayad na nasa "Needs checking" ng Collections report. */
    public function scopeInconsistent(Builder $query): Builder
    {
        return $query->valid()->whereNotIn('reservation_payments.id', self::consistent()->select('reservation_payments.id'));
    }
}
