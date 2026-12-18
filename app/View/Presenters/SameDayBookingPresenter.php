<?php

namespace App\View\Presenters;

use App\Enums\SameDayBookingRule;
use App\Support\SameDayBooking;

/**
 * Same-day booking card: choices, tinype na values pagkatapos ng bigong save, at closing time bawat session. Walang
 * query.
 */
final class SameDayBookingPresenter
{
    private const DEFAULT_MINUTES = SameDayBooking::SHORT_NOTICE_MINUTES;

    /**
     * @param  list<array{name: string, start: string, end: string, time: string, length: int}>  $sessions  OfficeHoursSessions::offeredSessions()
     * @param  array<string, mixed>  $old
     */
    public function __construct(private readonly SameDayBooking $saved, private readonly array $sessions, private readonly array $old, public readonly bool $failed) {}

    /** @return list<array{value: string, label: string, hint: string, checked: bool}> */
    public function choices(): array
    {
        return array_map(fn (SameDayBookingRule $rule) => ['value' => $rule->value, 'label' => $rule->label(), 'hint' => $rule->hint(),
            'checked' => $rule->value === $this->chosen()], SameDayBookingRule::cases());
    }

    public function minutes(): string
    {
        return match (true) {
            $this->failed && is_scalar($this->old['same_day_minutes'] ?? null) => (string) $this->old['same_day_minutes'],
            $this->saved->rule === SameDayBookingRule::SessionStart => (string) self::DEFAULT_MINUTES,
            default => (string) $this->saved->minutes,
        };
    }

    /** Pinakamaliit na number na tinatanggap ng field para sa napiling rule. */
    public function minimum(): int
    {
        return SameDayBooking::minMinutes(SameDayBookingRule::tryFrom($this->chosen()) ?? SameDayBookingRule::SessionStart);
    }

    public function showsShortNotice(): bool
    {
        return $this->chosen() === SameDayBookingRule::BeforeEnd->value && (int) $this->minutes() < SameDayBooking::SHORT_NOTICE_MINUTES;
    }

    private function chosen(): string
    {
        return $this->failed && is_string($this->old['same_day_rule'] ?? null) ? $this->old['same_day_rule'] : $this->saved->rule->value;
    }

    /** Naka-save na rule sa isang linya. */
    public function summary(): string
    {
        return 'Booking for today closes '.lcfirst($this->saved->description()).'.';
    }

    /** @return list<array{name: string, start: string, end: string, time: string, closes: string}> the saved rule on each session; the script updates it while choosing */
    public function preview(): array
    {
        return array_map(function (array $session) {
            $closes = $this->saved->closesAt('today', $session['start'], $session['end']);

            return [...$session, 'closes' => $closes->format('H:i') === '00:00' ? 'No same-day booking' : 'Closes at '.$closes->format('g:i A')];
        }, $this->sessions);
    }
}
