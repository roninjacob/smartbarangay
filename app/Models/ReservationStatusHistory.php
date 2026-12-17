<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Services\ReservationFollowups;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    /** Rows written by "Close without release" (only from Ready for Pickup; a resident's own reason can never match). */
    public function scopeReleaseClosures(Builder $query): Builder
    {
        return $query->where('from_status', ReservationStatus::ReadyForPickup->value)->where('to_status', ReservationStatus::Cancelled->value)
            ->where('notes', ReservationFollowups::CLOSED_WITHOUT_RELEASE);
    }

    /** Rows written by "Mark as missed". A resident's own reason never matches: they can cancel only a Pending request. */
    public function scopeMissed(Builder $query): Builder
    {
        return $query->where('from_status', ReservationStatus::ReadyForPickup->value)->where('to_status', ReservationStatus::Cancelled->value)
            ->where('notes', ReservationFollowups::MISSED);
    }

    /** Rows written by "Reopen request": nothing else moves a request out of Cancelled or Rejected. */
    public function scopeReopened(Builder $query): Builder
    {
        return $query->whereIn('from_status', [ReservationStatus::Cancelled->value, ReservationStatus::Rejected->value]);
    }

    /** Rows written when a certificate was released to the resident. */
    public function scopeReleased(Builder $query): Builder
    {
        return $query->where('to_status', ReservationStatus::Completed->value);
    }

    /** Changes made in a period (from/until in UTC, end exclusive). */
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
