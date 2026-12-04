<?php

namespace App\Models;

use App\Services\ResidencyProfileChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit records cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Audit records cannot be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Identity / address changes a resident made, newest first. */
    public function scopeResidencyChangesFor(Builder $query, User $resident): Builder
    {
        return $query->where('action', ResidencyProfileChanges::ACTION)->where('target_id', $resident->id)->latest('id');
    }
}
