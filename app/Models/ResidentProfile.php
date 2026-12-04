<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResidentProfile extends Model
{
    public const TEXT_LENGTHS = ['civil_status' => 80, 'occupation' => 120, 'address_street' => 255,
        'address_zone_purok' => 120, 'emergency_contact_name' => 255, 'emergency_contact_number' => 30];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['birthdate' => 'date', 'sitio_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sitio(): BelongsTo
    {
        return $this->belongsTo(Sitio::class);
    }

    /** Sitio name, or the legacy typed zone/purok when no sitio is chosen. */
    public function sitioLabel(): ?string
    {
        $name = $this->sitio_id ? Sitio::whereKey($this->sitio_id)->value('name') : null;

        return $name ?? (is_string($this->address_zone_purok) && trim($this->address_zone_purok) !== '' ? $this->address_zone_purok : null);
    }

    public function scopeWithSitio(Builder $query): Builder
    {
        return $query->whereNotNull('sitio_id');
    }
}
