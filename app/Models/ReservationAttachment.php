<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Isang file na in-upload ng resident para sa requirement ng request (nasa private storage). */
class ReservationAttachment extends Model
{
    protected $hidden = ['stored_path'];

    protected $fillable = [
        'reservation_id',
        'service_requirement_id',
        'reservation_requirement_id',
        'original_filename',
        'stored_path',
        'mime_type',
        'file_size',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'replaced_at' => 'immutable_datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function serviceRequirement(): BelongsTo
    {
        return $this->belongsTo(ServiceRequirement::class);
    }

    public function requirementSnapshot(): BelongsTo
    {
        return $this->belongsTo(ReservationRequirement::class, 'reservation_requirement_id');
    }
}
