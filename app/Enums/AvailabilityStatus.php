<?php

namespace App\Enums;

/** Kung puwede pang mag-book sa isang araw o slot (Manila time). Sa slots: Past, Full, FewLeft at Available. */
enum AvailabilityStatus: string
{
    case Past = 'past';
    case Closed = 'closed';
    case NotOpenYet = 'not_open_yet';
    case NoSlots = 'no_slots';
    case Full = 'full';
    case FewLeft = 'few_left';
    case Available = 'available';

    public function label(): string
    {
        return match ($this) {
            self::Past => 'Past',
            self::Closed => 'Closed',
            self::NotOpenYet => 'Not open yet',
            self::NoSlots => 'No sessions',
            self::Full => 'Full',
            self::FewLeft => 'Few left',
            self::Available => 'Available',
        };
    }

    public function isBookable(): bool
    {
        return $this === self::FewLeft || $this === self::Available;
    }
}
