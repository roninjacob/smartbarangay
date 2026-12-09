<?php

namespace App\Enums;

/** The groups of the Activity log. Every entry, recorded or read from another table, has exactly one. */
enum ActivityCategory: string
{
    case Security = 'security';
    case Requests = 'requests';
    case Payments = 'payments';
    case Pickup = 'pickup';
    case Certificates = 'certificates';
    case Settings = 'settings';
    case Accounts = 'accounts';
    case Exports = 'exports';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Security => 'Sign-in & security',
            self::Requests => 'Requests',
            self::Payments => 'Payments',
            self::Pickup => 'Check-in & pickup',
            self::Certificates => 'Certificates',
            self::Settings => 'Settings',
            self::Accounts => 'Resident accounts',
            self::Exports => 'Exports',
            self::System => 'System',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Security => 'lock',
            self::Requests => 'document',
            self::Payments => 'cash',
            self::Pickup => 'qr',
            self::Certificates => 'print',
            self::Settings => 'services',
            self::Accounts => 'users',
            self::Exports => 'download',
            self::System => 'chip',
        };
    }
}
