<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Command na ipinapadala sa scanner (halimbawa ON/OFF o restart). */
class IotDeviceCommand extends Model
{
    public const SET_ENABLED = 'set_enabled';

    public const RESTART = 'restart';

    // Takbo ng command: pending -> delivered -> (restarting) -> applied; o kaya failed, expired, superseded.
    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const RESTARTING = 'restarting';

    public const APPLIED = 'applied';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const SUPERSEDED = 'superseded';

    public const OPEN = [self::PENDING, self::DELIVERED, self::RESTARTING];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    // May milliseconds ang timestamps para masukat kung gaano kabilis sumagot ang device.
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'revision' => 'integer', 'delivered_at' => 'datetime',
            'acknowledged_at' => 'datetime', 'completed_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
