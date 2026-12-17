<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One open session (morning or afternoon) on one weekday (0 = Sunday, Philippine dates). Times are shared by all days. */
class OfficeHour extends Model
{
    public const MORNING = 'morning';

    public const AFTERNOON = 'afternoon';

    public const SESSIONS = [self::MORNING => 'Morning', self::AFTERNOON => 'Afternoon'];

    /** Suggested when nothing is saved yet. */
    public const DEFAULT_TIMES = [self::MORNING => ['08:00', '12:00'], self::AFTERNOON => ['13:00', '17:00']];

    public const SPECIAL_HOURS_LABEL = 'Special hours on this day';

    public const DEFAULT_WEEKDAYS = [1, 2, 3, 4, 5];

    public const DEFAULT_CAPACITY = 20;

    public const MAX_CAPACITY = 500;

    /** Monday first, for forms and summaries. */
    public const WEEK = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];

    private const MEMO = 'office_hour_session_times';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'capacity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => request()->attributes->remove(self::MEMO));
        static::deleted(fn () => request()->attributes->remove(self::MEMO));
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('weekday')->orderBy('session');
    }

    /** Morning for a start before noon, otherwise Afternoon. */
    public static function sessionOf(string $startTime): string
    {
        return substr($startTime, 0, 5) < '12:00' ? self::MORNING : self::AFTERNOON;
    }

    /**
     * "Morning" or "Afternoon" when the time range is exactly an office-hours session, otherwise null.
     * One query per request for the saved session times.
     */
    public static function sessionNameFor(string $startTime, string $endTime): ?string
    {
        return self::sessionTimes()[substr($startTime, 0, 5).'-'.substr($endTime, 0, 5)] ?? null;
    }

    /** Whether a session runs on other times than the saved office hours; false while no office hours are saved. */
    public static function isSpecialTime(string $startTime, string $endTime): bool
    {
        return self::sessionTimes() !== [] && self::sessionNameFor($startTime, $endTime) === null;
    }

    /** @return array<string, string>  "08:00-12:00" => "Morning" */
    private static function sessionTimes(): array
    {
        $times = request()->attributes->get(self::MEMO);
        if ($times === null) {
            $times = self::query()->get(['session', 'start_time', 'end_time'])
                ->mapWithKeys(fn (self $hour) => [substr($hour->start_time, 0, 5).'-'.substr($hour->end_time, 0, 5) => self::SESSIONS[$hour->session] ?? null])
                ->filter()->all();
            request()->attributes->set(self::MEMO, $times);
        }

        return $times;
    }
}
