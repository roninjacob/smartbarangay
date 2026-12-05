<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Days the barangay office does not take appointments: a date range, or weekly days (Philippine dates). */
class ScheduleClosure extends Model
{
    public const TYPE_DATES = 'dates';

    public const TYPE_WEEKLY = 'weekly';

    /** Carbon dayOfWeek numbers (0 = Sunday). */
    public const WEEKDAYS = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'weekdays' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Closures that cover at least one day between the two dates (inclusive). */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereDate('start_date', '<=', $to->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $from->toDateString()));
    }

    /** Closures that still cover today or a later day, soonest first. */
    public function scopeCurrentAndUpcoming(Builder $query, CarbonInterface $today): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today->toDateString()))
            ->orderBy('start_date')->orderBy('id');
    }

    public function coversDate(CarbonInterface $date): bool
    {
        $day = $date->toDateString();
        if ($day < $this->start_date->toDateString() || ($this->end_date && $day > $this->end_date->toDateString())) {
            return false;
        }

        return $this->type === self::TYPE_DATES || in_array($date->dayOfWeek, array_map('intval', $this->weekdays ?? []), true);
    }

    public function isWeekly(): bool
    {
        return $this->type === self::TYPE_WEEKLY;
    }

    /** For example "Dec 24 – Dec 26, 2026" or "Every Saturday and Sunday from Jan 2, 2027". */
    public function label(): string
    {
        $start = $this->start_date->format('M j, Y');
        if (! $this->isWeekly()) {
            return $this->end_date && ! $this->end_date->isSameDay($this->start_date) ? $start.' – '.$this->end_date->format('M j, Y') : $start;
        }
        $days = array_map(fn ($day) => self::WEEKDAYS[(int) $day], $this->weekdays ?? []);
        $names = count($days) > 1 ? implode(', ', array_slice($days, 0, -1)).' and '.end($days) : ($days[0] ?? '');

        return 'Every '.$names.($this->end_date ? ', '.$start.' – '.$this->end_date->format('M j, Y') : ' from '.$start);
    }
}
