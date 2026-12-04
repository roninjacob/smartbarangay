<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sitio of Barangay Calayo, managed by admins. Residents choose one for their address. */
class Sitio extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    public function residentProfiles(): HasMany
    {
        return $this->hasMany(ResidentProfile::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    /** Active sitios, plus the given current one even when inactive (a resident keeps their sitio). */
    public function scopeSelectableFor(Builder $query, ?int $currentId): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('is_active', true)
            ->when($currentId, fn (Builder $query) => $query->orWhere('id', $currentId)))->ordered();
    }

    /** Trimmed, single-spaced name. */
    public static function normalizeName(mixed $name): ?string
    {
        if (! is_string($name)) {
            return null;
        }
        $clean = preg_replace('/\s+/u', ' ', trim($name));

        return $clean === '' ? null : $clean;
    }
}
