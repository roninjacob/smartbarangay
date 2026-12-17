<?php

namespace App\Enums;

/** Why a Pending resident waits for a residency decision (User::pendingReason, User::scopeAwaitingResidencyReview). */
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

    /** True when the resident sent the profile back themselves (a residency_resubmissions row exists). */
    public function isResubmission(): bool
    {
        return in_array($this, [self::Resubmitted, self::ReviewRequested], true);
    }
}
