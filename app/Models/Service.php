<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Isang document service na puwedeng i-request (halimbawa Barangay Clearance), kasama ang fee at requirements. */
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

    /** Query: wala pang fee; hindi pa ito ma-request ng residents hangga't walang fee. */
    public function scopeMissingFee(Builder $query): Builder
    {
        return $query->whereNull('fee_amount');
    }

    /** Query: filter ng services list: "fee_missing" para sa active na walang fee; null kapag lahat. */
    public function scopeSetupFilter(Builder $query, ?string $filter): Builder
    {
        return $query->when($filter === 'fee_missing', fn (Builder $query) => $query->active()->missingFee());
    }

    /** Query: search ng services list sa pangalan o description. */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        $search = trim((string) $search);

        return $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('name', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%')));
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
