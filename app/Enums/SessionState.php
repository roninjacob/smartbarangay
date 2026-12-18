<?php

namespace App\Enums;

/** Ano ang sinasabi ng day panel ni admin tungkol sa isang session ngayon. "Off" ay session na pinatay lang. */
enum SessionState: string
{
    case Open = 'open';
    case BookingClosed = 'booking_closed';
    case InProgress = 'in_progress';
    case Ended = 'ended';
    case DayClosed = 'day_closed';
    case Off = 'off';

    /** Badge ng session. */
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

    /** Salita sa summary ng araw, halimbawa "1 open · 1 in progress". */
    public function countLabel(): string
    {
        return match ($this) {
            self::Open => 'open',
            self::DayClosed => 'closed',
            default => lcfirst($this->label()),
        };
    }

    /** Tone ng x-ui.badge. */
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
