<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Mga araw sa Manila time na sinusulat bilang "Today", "Yesterday" o "Dec 15, 2026" (ganito rin sa
 * message-thread-helpers.js).
 */
final class ManilaDay
{
    /** Key ng araw (Y-m-d) sa Manila time, pang-group. */
    public static function key(CarbonInterface $moment): string
    {
        return $moment->timezone('Asia/Manila')->toDateString();
    }

    /** "Today", "Yesterday" o ang petsa. */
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
