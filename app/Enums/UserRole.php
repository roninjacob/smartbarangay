<?php

namespace App\Enums;

/** Ang dalawang role ng system: Resident at Admin. */
enum UserRole: string
{
    case Resident = 'resident';
    case Admin = 'admin';
}
