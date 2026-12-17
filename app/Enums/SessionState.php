<?php

namespace App\Enums;

/** What the admin's day panel says about one session now. "Off" is only a session that was turned off. */
enum SessionState: string
{
    case Open = 'open';
    case BookingClosed = 'booking_closed';
    case InProgress = 'in_progress';
    case Ended = 'ended';
    case DayClosed = 'day_closed';
    case Off = 'off';

    /** The badge on the session. */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'On',
            self::BookingClosed => 'Booking closed',
            self::InProgress => 'In progress',
            self::Ended => 'Ended',
            self::DayClosed => 'Day closed',
            self::Off => 'Off',
        };
    }

    /** The word in the day's summary line, for example "1 open · 1 in progress". */
    public function countLabel(): string
    {
        return match ($this) {
            self::Open => 'open',
            self::DayClosed => 'closed',
            default => lcfirst($this->label()),
        };
    }

    /** x-ui.badge tone. */
    public function tone(): string
    {
        return match ($this) {
            self::Open => 'ok',
            self::InProgress => 'info',
            self::BookingClosed => 'warn',
            default => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Open, self::Ended => 'check',
            self::InProgress, self::BookingClosed => 'clock',
            self::DayClosed, self::Off => 'ban',
        };
    }
}
