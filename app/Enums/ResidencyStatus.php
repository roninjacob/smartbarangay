<?php

namespace App\Enums;

enum ResidencyStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case NeedsCorrection = 'needs_correction';
    case Rejected = 'rejected';

    public const BLOCKED_MESSAGE = 'Barangay Calayo residency approval is required before you can submit a new request. Review your residency status in Profile / Account Settings.';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending residency review',
            self::Approved => 'Residency approved',
            self::NeedsCorrection => 'Profile corrections requested',
            self::Rejected => 'Residency rejected',
        };
    }

    /** Badge icon, so the state is never shown by colour alone. */
    public function icon(): string
    {
        return match ($this) {
            self::Approved => 'check',
            self::Pending => 'clock',
            self::NeedsCorrection => 'alert',
            self::Rejected => 'x-circle',
        };
    }

    /** Badge colour tone (one of the reservation status tones in components.css). */
    public function tone(): string
    {
        return match ($this) {
            self::Approved => 'completed',
            self::Pending => 'pending',
            self::NeedsCorrection => 'under_review',
            self::Rejected => 'rejected',
        };
    }
}
