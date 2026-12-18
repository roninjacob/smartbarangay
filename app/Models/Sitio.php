<?php

namespace App\Models;

use App\Services\ResidentIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Isang sitio ng Barangay Calayo, hawak ni admin. Pumipili dito ang residents para sa address nila. */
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

    /** Query: alphabetical ayon sa pangalan, hindi pinapansin ang capital letters. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByRaw('LOWER(name)')->orderBy('id');
    }

    /** Query: search ng sitios list sa pangalan. */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);

        return $query->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'));
    }

    /** Query: active na sitios, kasama ang kasalukuyang sitio ng resident kahit inactive. */
    public function scopeSelectableFor(Builder $query, ?int $currentId): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('is_active', true)
            ->when($currentId, fn (Builder $query) => $query->orWhere('id', $currentId)))->ordered();
    }

    /** Pangalan na walang sobrang spaces. */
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
     * Binubuo ulit ang users.address ng residents sa sitio pagkatapos i-rename. Walang reset ng residency at hindi
     * ginagalaw ang requests (may sariling snapshot ng address ang bawat isa).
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
