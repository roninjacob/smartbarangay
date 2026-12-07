<?php

namespace App\Models;

use App\Services\ResidentIdentity;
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

    /** Alphabetical by name, ignoring letter case. The legacy sort_order column is no longer used. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByRaw('LOWER(name)')->orderBy('id');
    }

    /** Sitios list search: the name contains the text typed. */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);

        return $query->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'));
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Recompute users.address for residents in this sitio after a rename. No residency reset and no
     * reservation change: requests keep the address text stored in their own snapshot.
     */
    public function recomputeResidentAddresses(): int
    {
        $count = 0;
        $this->residentProfiles()->orderBy('id')->chunkById(100, function ($profiles) use (&$count) {
            foreach ($profiles as $profile) {
                $user = User::whereKey($profile->user_id)->lockForUpdate()->first();
                if (! $user) {
                    continue;
                }
                $user->forceFill(['address' => ResidentIdentity::address($profile)])->save();
                $count++;
            }
        });

        return $count;
    }
}
