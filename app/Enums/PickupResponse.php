<?php

namespace App\Enums;

/** What the resident answered to "Will you come?". No answer is null. */
enum PickupResponse: string
{
    case Confirmed = 'confirmed';
    case CannotAttend = 'cannot_attend';
    /** The office closed the other day the resident had chosen, so they may choose again. */
    case DayClosed = 'day_closed';
}
