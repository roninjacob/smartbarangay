<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Service extends Model
{
    protected $fillable = [
        'name',
        'description',
        'fee_amount',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'fee_amount' => 'decimal:2',
        ];
    }

    public function serviceRequirements(): HasMany
    {
        return $this->hasMany(ServiceRequirement::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function documentTemplate(): HasOne
    {
        return $this->hasOne(ServiceDocumentTemplate::class);
    }

    public function dynamicDocumentTemplate(): HasOne
    {
        return $this->hasOne(DocumentTemplate::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeAlphabetical(Builder $query): Builder
    {
        return $query->orderBy('name')->orderBy('id');
    }

    public function scopeByName(Builder $query): Builder
    {
        return $query->orderBy('name');
    }
}
