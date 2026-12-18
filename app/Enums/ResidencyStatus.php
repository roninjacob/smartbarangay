<?php

namespace App\Enums;

/** Status ng residency ng resident: Pending, Approved o Rejected. */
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

    /** Icon ng badge, para hindi kulay lang ang basehan. */
    public function icon(): string
    {
        return match ($this) {
            self::Approved => 'check',
            self::Pending => 'clock',
            self::NeedsCorrection => 'alert',
            self::Rejected => 'x-circle',
        };
    }

    /** Kulay ng badge (isa sa mga tone ng status sa components.css). */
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
