<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Isang plain text na message. Official record ito: hindi ine-edit o binubura. */
class Message extends Model
{
    public const BODY_LENGTH = 1000;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_office' => 'boolean', 'sent_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Messages cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Messages cannot be deleted.'));
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(MessageThread::class, 'message_thread_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
