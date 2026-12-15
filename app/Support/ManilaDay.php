<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Calendar days in Philippine time, worded as "Today", "Yesterday" or "Dec 15, 2026" (message-thread-helpers.js does the same). */
final class ManilaDay
{
    public static function key(CarbonInterface $moment): string
    {
        return $moment->timezone('Asia/Manila')->toDateString();
    }

    public static function label(CarbonInterface $moment): string
    {
        $today = now('Asia/Manila');

        return match (self::key($moment)) {
            $today->toDateString() => 'Today',
            $today->subDay()->toDateString() => 'Yesterday',
            default => $moment->timezone('Asia/Manila')->format('M j, Y'),
        };
    }
}
