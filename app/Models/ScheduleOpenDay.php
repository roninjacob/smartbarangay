<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A date the office opens although a weekly closure covers it. A date-range closure still wins. */
class ScheduleOpenDay extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString());
    }

    public function scopeUpcoming(Builder $query, CarbonInterface $today): Builder
    {
        return $query->whereDate('date', '>=', $today->toDateString())->orderBy('date');
    }
}
