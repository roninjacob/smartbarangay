<?php

namespace App\Models;

use App\Services\ResidencyProfileChanges;
use App\Support\ActivityEvents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Isang row ng Activity log (sino, ano, kailan, at ang luma at bagong values). */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit records cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Audit records cannot be deleted.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Query: bilang ng bigo at na-block na sign-in sa isang period (from/until sa UTC, hindi kasama ang dulo; null
     * kapag lahat).
     */
    public static function signInProblemCounts(?array $period): array
    {
        $counts = static::query()->whereIn('action', [ActivityEvents::LOGIN_FAILED, ActivityEvents::LOGIN_THROTTLED])
            ->when($period !== null, fn (Builder $query) => $query->where('created_at', '>=', $period['from'])->where('created_at', '<', $period['until']))
            ->groupBy('action')->selectRaw('action, COUNT(*) AS total')->pluck('total', 'action');

        return ['failed' => (int) ($counts[ActivityEvents::LOGIN_FAILED] ?? 0), 'throttled' => (int) ($counts[ActivityEvents::LOGIN_THROTTLED] ?? 0)];
    }

    /** Query: mga pickup na inilipat ng resident sa ibang araw sa isang period. */
    public function scopePickupDayChangesIn(Builder $query, array $period): Builder
    {
        return $query->where('action', ActivityEvents::PICKUP_DAY_CHANGED)->where('created_at', '>=', $period['from'])->where('created_at', '<', $period['until']);
    }

    /** Query: mga binago ng resident sa pangalan o address, pinakabago muna. */
    public function scopeResidencyChangesFor(Builder $query, User $resident): Builder
    {
        return $query->where('action', ResidencyProfileChanges::ACTION)->where('target_id', $resident->id)->latest('id');
    }
}
