<?php

namespace App\Models;

use App\Enums\ResidencyCorrectionField;
use App\Enums\ResidencyStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Decision ng office sa residency ng resident (approve, reject o ipaayos). */
class ResidencyReview extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_status' => ResidencyStatus::class, 'to_status' => ResidencyStatus::class,
            'fields_to_fix' => 'array', 'profile_snapshot' => 'array', 'reviewed_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Residency decisions cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Residency decisions cannot be deleted.'));
    }

    /** @return list<ResidencyCorrectionField> What the office asked to correct, in display order. */
    public function correctionFields(): array
    {
        return ResidencyCorrectionField::fromValues($this->fields_to_fix);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
