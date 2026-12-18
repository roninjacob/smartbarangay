<?php

namespace App\Models;

use App\Support\SameDayBooking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Isang setting ng buong barangay na sine-set ni admin, naka-save ayon sa key. */
class BarangaySetting extends Model
{
    public const PUNONG_BARANGAY = 'punong_barangay_name';

    public const SECRETARY = 'barangay_secretary_name';

    /** Pangalan ng officials, naka-key gaya ng system fields ng certificate na nagpi-print nito. */
    public const OFFICIALS = [self::PUNONG_BARANGAY => 'Punong Barangay', self::SECRETARY => 'Barangay Secretary'];

    /**
     * Kailan nagsasara ang booking para sa araw na ito, naka-save gaya ng SameDayBooking::stored(), halimbawa
     * "before_end:60".
     */
    public const SAME_DAY_BOOKING = 'same_day_booking';

    protected $guarded = ['*'];

    public function scopeOfficials(Builder $query): Builder
    {
        return $query->whereIn('key', array_keys(self::OFFICIALS));
    }

    /**
     * Ang naka-save na rule, o ang default (sarado pagsimula ng session). Kapag naka-lock ang read, pinakabagong value
     * ang nakikita.
     */
    public static function sameDayBooking(bool $lock = false): SameDayBooking
    {
        return SameDayBooking::fromStored(static::query()->where('key', self::SAME_DAY_BOOKING)
            ->when($lock, fn (Builder $query) => $query->sharedLock())->value('value'));
    }

    /** Kasalukuyang pangalan ng officials; null kapag hindi pa na-set. */
    public static function officialNames(): array
    {
        $saved = static::query()->officials()->pluck('value', 'key');

        return collect(self::OFFICIALS)->map(fn ($label, $key) => filled($saved[$key] ?? null) ? $saved[$key] : null)->all();
    }
}
