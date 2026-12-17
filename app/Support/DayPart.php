<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Day or night in Barangay Calayo; the banners and the sign-in pages draw the sun or the moon with it. */
final class DayPart
{
    public const DAY = 'day';

    public const NIGHT = 'night';

    public static function current(): string
    {
        $hour = Carbon::now('Asia/Manila')->hour;

        return $hour >= 6 && $hour < 18 ? self::DAY : self::NIGHT;
    }
}
