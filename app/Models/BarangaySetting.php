<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One barangay-wide value set by an Admin, stored once by key. */
class BarangaySetting extends Model
{
    public const PUNONG_BARANGAY = 'punong_barangay_name';

    public const SECRETARY = 'barangay_secretary_name';

    /** The officials' names, keyed like the certificate system fields that print them. */
    public const OFFICIALS = [self::PUNONG_BARANGAY => 'Punong Barangay', self::SECRETARY => 'Barangay Secretary'];

    protected $guarded = ['*'];

    public function scopeOfficials(Builder $query): Builder
    {
        return $query->whereIn('key', array_keys(self::OFFICIALS));
    }

    /** Current officials' names; a name that was never set is null. */
    public static function officialNames(): array
    {
        $saved = static::query()->officials()->pluck('value', 'key');

        return collect(self::OFFICIALS)->map(fn ($label, $key) => filled($saved[$key] ?? null) ? $saved[$key] : null)->all();
    }
}
