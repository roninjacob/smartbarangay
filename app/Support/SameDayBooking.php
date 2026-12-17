<?php

namespace App\Support;

use App\Enums\SameDayBookingRule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The one rule for when booking a session closes on its own day (Philippine time). It never touches another day:
 * a closing time that would fall on the day before means the session takes no same-day booking.
 * Schedule::scopeAcceptingBookings() is the same rule in SQL; same-day-booking-helpers.js shows it to the admin.
 */
final readonly class SameDayBooking
{
    public const MAX_MINUTES = 480;

    /** "Before the session ends" needs this much, so residents have time to come. */
    public const MIN_BEFORE_END = 30;

    /** Under this much before the end, the admin sees a warning; this close to closing, the resident does. */
    public const SHORT_NOTICE_MINUTES = 60;

    public const MIN_BEFORE_END_NOTE = 'At least 30 minutes so residents have time to come.';

    public const SHORT_NOTICE_WARNING = 'With less than an hour, residents may book when there is little time left to come. We recommend at least 60 minutes.';

    public const CLOSED_MESSAGE = 'Booking for this session has closed. Please choose another session or day.';

    public const PREPARE_NOTE = 'Same-day request — the office may need time to prepare your document.';

    public int $minutes;

    public function __construct(public SameDayBookingRule $rule = SameDayBookingRule::SessionStart, int $minutes = 0)
    {
        $this->minutes = $rule === SameDayBookingRule::SessionStart ? 0 : max(self::minMinutes($rule), min(self::MAX_MINUTES, $minutes));
    }

    public static function minMinutes(SameDayBookingRule $rule): int
    {
        return $rule === SameDayBookingRule::BeforeEnd ? self::MIN_BEFORE_END : 0;
    }

    /** From the stored text, for example "before_end:60"; anything else is the default. */
    public static function fromStored(?string $value): self
    {
        [$rule, $minutes] = array_pad(explode(':', (string) $value, 2), 2, '0');

        return new self(SameDayBookingRule::tryFrom($rule) ?? SameDayBookingRule::SessionStart, (int) $minutes);
    }

    public function stored(): string
    {
        return $this->rule->value.':'.$this->minutes;
    }

    /**
     * The first moment the session can no longer be booked: never before midnight of its own day, and with
     * "before it ends" never before its start (a session shorter than the minutes closes when it starts).
     */
    public function closesAt(string $date, string $startTime, string $endTime): CarbonImmutable
    {
        $day = CarbonImmutable::parse($date, 'Asia/Manila')->startOfDay();
        $start = $day->setTimeFromTimeString($startTime);

        return match ($this->rule) {
            SameDayBookingRule::SessionStart => $start,
            SameDayBookingRule::BeforeStart => $start->subMinutes($this->minutes)->max($day),
            SameDayBookingRule::BeforeEnd => $day->setTimeFromTimeString($endTime)->subMinutes($this->minutes)->max($start),
        };
    }

    public function isOpen(string $date, string $startTime, string $endTime, CarbonInterface $now): bool
    {
        return $this->closesAt($date, $startTime, $endTime)->gt($now);
    }

    /** Said on a session that still takes bookings but closes in less than an hour; null otherwise. */
    public function closingSoonNote(string $date, string $startTime, string $endTime, CarbonInterface $now): ?string
    {
        $closes = $this->closesAt($date, $startTime, $endTime);

        return $closes->gt($now) && $closes->lt(CarbonImmutable::instance($now)->addMinutes(self::SHORT_NOTICE_MINUTES))
            ? 'Closes at '.$closes->format('g:i A').' — less than 1 hour from now. If you can\'t make it today, choose another day.' : null;
    }

    /** Booking during the session leaves the office little time, so residents are told. */
    public function needsPrepareNote(): bool
    {
        return $this->rule === SameDayBookingRule::BeforeEnd;
    }

    /** "1 hour 30 minutes before the session ends", for the card and the activity log. */
    public function description(): string
    {
        return match (true) {
            $this->minutes > 0 => self::duration($this->minutes).' '.lcfirst($this->rule->label()),
            default => SameDayBookingRule::SessionStart->label(),
        };
    }

    /** "45 minutes", "1 hour" or "1 hour 30 minutes". */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return implode(' ', array_filter([
            $hours > 0 ? $hours.' '.($hours === 1 ? 'hour' : 'hours') : null,
            $rest > 0 || $hours === 0 ? $rest.' '.($rest === 1 ? 'minute' : 'minutes') : null,
        ]));
    }
}
