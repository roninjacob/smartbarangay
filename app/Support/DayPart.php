<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Umaga o gabi sa Barangay Calayo; dito nakabase kung araw o buwan ang nakadrawing sa banners at sign-in pages. */
final class DayPart
{
    public const DAY = 'day';

    public const NIGHT = 'night';

    /** "day" o "night" ayon sa oras ngayon sa Manila. */
    public static function current(): string
    {
        $hour = Carbon::now('Asia/Manila')->hour;

        return $hour >= 6 && $hour < 18 ? self::DAY : self::NIGHT;
    }
}
