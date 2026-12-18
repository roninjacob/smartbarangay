<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Services\ReservationFollowups;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Isang pagpapalit ng status ng request, kasama sino, kailan at bakit. */
class ReservationStatusHistory extends Model
{
    protected $fillable = [
        'reservation_id',
        'from_status',
        'to_status',
        'changed_by',
        'notes',
        'resident_message',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => ReservationStatus::class,
            'to_status' => ReservationStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    /** Query: rows na gawa ng "Close without release" (galing lang sa Ready for Pickup). */
    public function scopeReleaseClosures(Builder $query): Builder
    {
        return $query->where('from_status', ReservationStatus::ReadyForPickup->value)->where('to_status', ReservationStatus::Cancelled->value)
            ->where('notes', ReservationFollowups::CLOSED_WITHOUT_RELEASE);
    }

    /**
     * Query: rows na gawa ng "Mark as missed". Hindi kasama ang cancel ng resident dahil Pending lang ang puwede niyang
     * i-cancel.
     */
    public function scopeMissed(Builder $query): Builder
    {
        return $query->where('from_status', ReservationStatus::ReadyForPickup->value)->where('to_status', ReservationStatus::Cancelled->value)
            ->where('notes', ReservationFollowups::MISSED);
    }

    /** Query: rows na gawa ng "Reopen request": ito lang ang naglalabas sa request mula Cancelled o Rejected. */
    public function scopeReopened(Builder $query): Builder
    {
        return $query->whereIn('from_status', [ReservationStatus::Cancelled->value, ReservationStatus::Rejected->value]);
    }

    /** Query: rows nung ibinigay na ang certificate sa resident. */
    public function scopeReleased(Builder $query): Builder
    {
        return $query->where('to_status', ReservationStatus::Completed->value);
    }

    /** Query: mga pagbabago sa isang period (from/until sa UTC, hindi kasama ang dulo). */
    public function scopeChangedIn(Builder $query, array $period): Builder
    {
        return $query->where('changed_at', '>=', $period['from'])->where('changed_at', '<', $period['until']);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
