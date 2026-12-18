<?php

namespace App\Enums;

/** Sagot ng resident sa "Will you come?". Null kapag wala pang sagot. */
enum PickupResponse: string
{
    case Confirmed = 'confirmed';
    case CannotAttend = 'cannot_attend';
    /** Isinara ng office ang ibang araw na pinili ng resident, kaya puwede siyang pumili ulit. */
    case DayClosed = 'day_closed';
}
