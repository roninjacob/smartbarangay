<?php

namespace App\View\Presenters;

/**
 * Values ng office-hours form: pagkatapos ng bigong save, bumabalik ang pinasang values; kung hindi, ang naka-save na
 * settings (OfficeHoursSessions::settings()). Walang query.
 */
final class OfficeHoursFormPresenter
{
    /**
     * @param  array{saved: bool, times: array<string, array{0: string, 1: string}>, capacity: int, days: array<int, array{open: bool, morning: bool, afternoon: bool, capacity: ?int}>}  $settings
     * @param  array<string, mixed>  $old  the old input of the failed request
     */
    public function __construct(private readonly array $settings, private readonly array $old, private readonly bool $failed) {}

    public function failed(): bool
    {
        return $this->failed;
    }

    /** Bukas ang editor hangga't hindi pa naka-save ang office hours, at pagkatapos ng bigong save. */
    public function open(): bool
    {
        return ! $this->settings['saved'] || $this->failed;
    }

    public function value(string $key, mixed $saved): mixed
    {
        $old = data_get($this->old, $key);

        return $this->failed && is_scalar($old) ? $old : $saved;
    }

    public function checked(string $key, bool $saved): bool
    {
        return $this->failed ? (bool) data_get($this->old, $key) : $saved;
    }

    /** Bukas agad ang "Different number per day" kapag may araw na sariling number (naka-save o kaka-submit). */
    public function perDayOpen(): bool
    {
        return collect($this->settings['days'])->contains(fn (array $day) => $day['capacity'] !== null)
            || ($this->failed && collect((array) ($this->old['days'] ?? []))->contains(fn ($day) => filled($day['capacity'] ?? null)));
    }
}
