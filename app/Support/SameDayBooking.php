<?php

namespace App\Support;

use App\Enums\SameDayBookingRule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Iisang rule kung kailan nagsasara ang booking ng session sa mismong araw nito (Manila time). Hindi ginagalaw ang
 * ibang araw: kapag ang closing time ay mapupunta sa araw bago nito, walang same-day booking ang session. Ganito rin
 * ang rule sa SQL sa Schedule::scopeAcceptingBookings(); ang same-day-booking-helpers.js ang nagpapakita nito kay
 * admin.
 */
final readonly class SameDayBooking
{
    public const MAX_MINUTES = 480;

    /** Ganito katagal ang minimum ng "Before the session ends" para may oras pang makarating ang residents. */
    public const MIN_BEFORE_END = 30;

    /** Kapag kulang dito bago matapos, may warning si admin; ganito rin kalapit bago magsara, may note ang resident. */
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

    /** Pinakamaliit na minutes na puwede sa napiling rule. */
    public static function minMinutes(SameDayBookingRule $rule): int
    {
        return $rule === SameDayBookingRule::BeforeEnd ? self::MIN_BEFORE_END : 0;
    }

    /** Galing sa naka-save na text, halimbawa "before_end:60"; default kapag iba. */
    public static function fromStored(?string $value): self
    {
        [$rule, $minutes] = array_pad(explode(':', (string) $value, 2), 2, '0');

        return new self(SameDayBookingRule::tryFrom($rule) ?? SameDayBookingRule::SessionStart, (int) $minutes);
    }

    /** Text na sine-save sa settings, halimbawa "before_end:60". */
    public function stored(): string
    {
        return $this->rule->value.':'.$this->minutes;
    }

    /**
     * Unang oras na hindi na puwedeng i-book ang session: hindi bago mag-hatinggabi ng araw nito, at sa "before it
     * ends" hindi bago magsimula (ang session na mas maikli sa minutes ay nagsasara pagsimula).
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

    /** True kapag puwede pang mag-book ng session ngayon. */
    public function isOpen(string $date, string $startTime, string $endTime, CarbonInterface $now): bool
    {
        return $this->closesAt($date, $startTime, $endTime)->gt($now);
    }

    /** Note sa session na tumatanggap pa pero magsasara na sa loob ng isang oras; null kung hindi. */
    public function closingSoonNote(string $date, string $startTime, string $endTime, CarbonInterface $now): ?string
    {
        $closes = $this->closesAt($date, $startTime, $endTime);

        return $closes->gt($now) && $closes->lt(CarbonImmutable::instance($now)->addMinutes(self::SHORT_NOTICE_MINUTES))
            ? 'Closes at '.$closes->format('g:i A').' — less than 1 hour from now. If you can\'t make it today, choose another day.' : null;
    }

    /** Kapag puwedeng mag-book habang nagsi-session, kaunti ang oras ng office, kaya sinasabihan ang residents. */
    public function needsPrepareNote(): bool
    {
        return $this->rule === SameDayBookingRule::BeforeEnd;
    }

    /** "1 hour 30 minutes before the session ends", para sa card at activity log. */
    public function description(): string
    {
        return match (true) {
            $this->minutes > 0 => self::duration($this->minutes).' '.lcfirst($this->rule->label()),
            default => SameDayBookingRule::SessionStart->label(),
        };
    }

    /** "45 minutes", "1 hour" o "1 hour 30 minutes". */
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
