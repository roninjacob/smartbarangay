<?php

namespace App\Models;

use App\Enums\ResidencyPendingReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** A resident's answer to a residency decision: "Submit for review" or "Request review again". Never edited. */
class ResidencyResubmission extends Model
{
    public const NOTE_LENGTH = 500;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['kind' => ResidencyPendingReason::class, 'submitted_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Residency resubmissions cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Residency resubmissions cannot be deleted.'));
    }

    /** The decision this answers; null only for accounts without a recorded decision. */
    public function review(): BelongsTo
    {
        return $this->belongsTo(ResidencyReview::class, 'residency_review_id');
    }

    /** No later decision exists, so the office still has to answer. */
    public function scopeUnanswered(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($later) => $later->selectRaw('1')->from('residency_reviews')
            ->whereColumn('residency_reviews.user_id', 'residency_resubmissions.user_id')
            ->whereRaw('residency_reviews.id > COALESCE(residency_resubmissions.residency_review_id, 0)'));
    }
}
