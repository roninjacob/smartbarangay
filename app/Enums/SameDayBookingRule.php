<?php

namespace App\Enums;

/** When residents can no longer book a session of today (admin Schedules page, "Same-day booking"). */
enum SameDayBookingRule: string
{
    case SessionStart = 'session_start';
    case BeforeStart = 'before_start';
    case BeforeEnd = 'before_end';

    public function label(): string
    {
        return match ($this) {
            self::SessionStart => 'When the session starts',
            self::BeforeStart => 'Before the session starts',
            self::BeforeEnd => 'Before the session ends',
        };
    }

    /** One plain sentence for the office under each choice. */
    public function hint(): string
    {
        return match ($this) {
            self::SessionStart => 'Residents can book until the session opens.',
            self::BeforeStart => 'Gives the office time to prepare before residents arrive.',
            self::BeforeEnd => 'Residents can still book while the session is going on.',
        };
    }
}
