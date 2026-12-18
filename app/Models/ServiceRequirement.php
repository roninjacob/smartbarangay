<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Isang requirement ng service na kailangang ipasa ng resident. */
class ServiceRequirement extends Model
{
    protected $fillable = [
        'service_id',
        'name',
        'description',
        'is_required',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReservationAttachment::class);
    }

    public function scopeAlphabetical(Builder $query): Builder
    {
        return $query->orderBy('name')->orderBy('id');
    }
}
