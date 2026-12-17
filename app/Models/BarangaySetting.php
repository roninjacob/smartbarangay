<?php

namespace App\Models;

use App\Support\SameDayBooking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One barangay-wide value set by an Admin, stored once by key. */
class BarangaySetting extends Model
{
    public const PUNONG_BARANGAY = 'punong_barangay_name';

    public const SECRETARY = 'barangay_secretary_name';

    /** The officials' names, keyed like the certificate system fields that print them. */
    public const OFFICIALS = [self::PUNONG_BARANGAY => 'Punong Barangay', self::SECRETARY => 'Barangay Secretary'];

    /** When booking for today closes, stored as SameDayBooking::stored(), for example "before_end:60". */
    public const SAME_DAY_BOOKING = 'same_day_booking';

    protected $guarded = ['*'];

    public function scopeOfficials(Builder $query): Builder
    {
        return $query->whereIn('key', array_keys(self::OFFICIALS));
    }

    /** The saved rule, or the default (closes when the session starts). A locking read sees the latest committed value. */
    public static function sameDayBooking(bool $lock = false): SameDayBooking
    {
        return SameDayBooking::fromStored(static::query()->where('key', self::SAME_DAY_BOOKING)
            ->when($lock, fn (Builder $query) => $query->sharedLock())->value('value'));
    }

    /** Current officials' names; a name that was never set is null. */
    public static function officialNames(): array
    {
        $saved = static::query()->officials()->pluck('value', 'key');

        return collect(self::OFFICIALS)->map(fn ($label, $key) => filled($saved[$key] ?? null) ? $saved[$key] : null)->all();
    }
}
