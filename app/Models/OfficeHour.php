<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Isang bukas na session (morning o afternoon) sa isang araw ng linggo (0 = Sunday). Pareho ang oras sa lahat ng araw.
 */
class OfficeHour extends Model
{
    public const MORNING = 'morning';

    public const AFTERNOON = 'afternoon';

    public const SESSIONS = [self::MORNING => 'Morning', self::AFTERNOON => 'Afternoon'];

    /** Suggested na oras kapag wala pang naka-save. */
    public const DEFAULT_TIMES = [self::MORNING => ['08:00', '12:00'], self::AFTERNOON => ['13:00', '17:00']];

    public const SPECIAL_HOURS_LABEL = 'Special hours on this day';

    public const DEFAULT_WEEKDAYS = [1, 2, 3, 4, 5];

    public const DEFAULT_CAPACITY = 20;

    public const MAX_CAPACITY = 500;

    /** Monday muna, para sa forms at summaries. */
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

    /** Morning kapag bago magtanghali nagsimula, kung hindi Afternoon. */
    public static function sessionOf(string $startTime): string
    {
        return substr($startTime, 0, 5) < '12:00' ? self::MORNING : self::AFTERNOON;
    }

    /**
     * "Morning" o "Afternoon" kapag eksaktong office-hours session ang oras, kung hindi null. Isang query lang bawat
     * request para sa naka-save na oras.
     */
    public static function sessionNameFor(string $startTime, string $endTime): ?string
    {
        return self::savedSessions()['names'][substr($startTime, 0, 5).'-'.substr($endTime, 0, 5)] ?? null;
    }

    /**
     * True kapag hindi eksaktong ganitong session ang inaalok ng office hours sa araw na ito (ibang oras, o
     * session/araw na hindi na bukas). False kapag wala pang naka-save na office hours.
     */
    public static function isSpecialTime(int $weekday, string $startTime, string $endTime): bool
    {
        $offered = self::savedSessions()['offered'];

        return $offered !== [] && ! isset($offered[$weekday.' '.substr($startTime, 0, 5).'-'.substr($endTime, 0, 5)]);
    }

    /** @return array{names: array<string, string>, offered: array<string, bool>}  "08:00-12:00" => "Morning", and "1 08:00-12:00" => true */
    private static function savedSessions(): array
    {
        $saved = request()->attributes->get(self::MEMO);
        if ($saved === null) {
            $saved = ['names' => [], 'offered' => []];
            foreach (self::query()->get(['weekday', 'session', 'start_time', 'end_time']) as $hour) {
                $time = substr($hour->start_time, 0, 5).'-'.substr($hour->end_time, 0, 5);
                $saved['names'][$time] = self::SESSIONS[$hour->session] ?? null;
                $saved['offered'][$hour->weekday.' '.$time] = true;
            }
            request()->attributes->set(self::MEMO, $saved);
        }

        return $saved;
    }
}
