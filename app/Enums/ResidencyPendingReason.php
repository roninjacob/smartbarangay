<?php

namespace App\Enums;

/** Kung bakit naghihintay ng residency decision ang isang Pending na resident. */
enum ResidencyPendingReason: string
{
    case NewAccount = 'new';
    case Changed = 'changed';
    case Resubmitted = 'resubmitted';
    case ReviewRequested = 'review_requested';

    public function label(): string
    {
        return match ($this) {
            self::NewAccount => 'New account',
            self::Changed => 'Changed after approval',
            self::Resubmitted => 'Resubmitted after corrections',
            self::ReviewRequested => 'Review requested after rejection',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NewAccount => 'account',
            self::Changed => 'edit',
            self::Resubmitted => 'refresh',
            self::ReviewRequested => 'history',
        };
    }

    /** True kapag ang resident mismo ang nagpasa ulit ng profile (may residency_resubmissions row). */
    public function isResubmission(): bool
    {
        return in_array($this, [self::Resubmitted, self::ReviewRequested], true);
    }
}
