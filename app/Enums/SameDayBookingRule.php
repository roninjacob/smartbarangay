<?php

namespace App\Enums;

/** Kung kailan hindi na puwedeng mag-book ng session ngayong araw (Schedules page ni admin, "Same-day booking"). */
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

    /** Isang simpleng pangungusap para sa office sa ilalim ng bawat choice. */
    public function hint(): string
    {
        return match ($this) {
            self::SessionStart => 'Residents can book until the session opens.',
            self::BeforeStart => 'Gives the office time to prepare before residents arrive.',
            self::BeforeEnd => 'Residents can still book while the session is going on.',
        };
    }
}
