<?php

namespace App\Support;

/** One "Needs your attention" row: what needs doing, how many, how urgent, and where to do it. */
final class AttentionItem
{
    public const URGENT = 'urgent';

    public const ACTION = 'action';

    public const INFO = 'info';

    public const SEVERITY_ORDER = [self::URGENT => 0, self::ACTION => 1, self::INFO => 2];

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly int $count,
        public readonly string $severity,
        public readonly string $reason,
        public readonly string $url,
        public readonly string $action,
        public readonly string $icon = 'status',
        public readonly bool $showCount = true,
    ) {}

    /**
     * Keeps items with a count above zero, urgent first, then action, then info (stable within a severity).
     *
     * @param  list<self>  $items
     * @return list<self>
     */
    public static function visible(array $items): array
    {
        $items = array_values(array_filter($items, fn (self $item) => $item->count > 0));
        usort($items, fn (self $a, self $b) => self::SEVERITY_ORDER[$a->severity] <=> self::SEVERITY_ORDER[$b->severity]);

        return $items;
    }
}
