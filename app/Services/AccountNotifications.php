<?php

namespace App\Services;

use App\Enums\ResidencyCorrectionField;
use App\Enums\ResidencyPendingReason;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\ResidencyResubmission;
use App\Models\ResidencyReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Account and residency notifications, stored by NotificationStore inside the business transaction. Residency
 * decisions and account status changes also go out by email (ResidentEmails, after the transaction commits).
 */
class AccountNotifications
{
    public const ADMIN_RESIDENT_REVIEW = 'admin.resident_review';

    public const RESIDENT_RESIDENCY_DECISION = 'resident.residency_decision';

    public const RESIDENT_RESIDENCY_RESET = 'resident.residency_reset';

    public const RESIDENT_ACCOUNT_REACTIVATED = 'resident.account_reactivated';

    public const ADMIN_CONTACT_UPDATED = 'admin.contact_updated';

    public const ADMIN_PHOTO_UPDATED = 'admin.photo_updated';

    public const RESIDENT_TYPES = [self::RESIDENT_RESIDENCY_DECISION, self::RESIDENT_RESIDENCY_RESET, self::RESIDENT_ACCOUNT_REACTIVATED];

    public const ADMIN_TYPES = [self::ADMIN_RESIDENT_REVIEW, self::ADMIN_CONTACT_UPDATED, self::ADMIN_PHOTO_UPDATED];

    public const DECISION_MESSAGES = [
        'approved' => 'Your Barangay Calayo residency is approved. You can now submit document requests.',
        'needs_correction' => 'The barangay office asked you to correct your profile. Open your profile, correct it, then choose "Submit for review".',
        'rejected' => 'Your residency in Barangay Calayo was not approved. Open your profile to see the message from the office.',
        'pending' => 'Your residency is back in review.',
    ];

    /** Titles say the decision itself, so it is clear before the notification is opened. */
    private const DECISION_TITLES = ['approved' => 'Residency Approved', 'needs_correction' => 'Please Correct Your Profile',
        'rejected' => 'Residency Not Approved', 'pending' => 'Residency Back in Review'];

    public function __construct(private readonly NotificationStore $store, private readonly ResidentEmails $emails) {}

    /** A resident finished email verification and is waiting for the first residency review. */
    public function newResidentWaiting(User $resident): void
    {
        $this->guard($resident);
        if ($resident->residency_status !== ResidencyStatus::Pending) {
            return;
        }
        $this->toAdmins($resident, 'account:new-resident:'.$resident->id.':'.$resident->residency_revision,
            'New Resident Account', $resident->name.' created an account and is waiting for residency review.');
    }

    /** An admin saved a residency decision (UserController::reviewResidency). */
    public function residencyDecision(User $resident, ResidencyReview $review): void
    {
        $this->guard($resident);
        $status = $review->to_status;
        $key = 'account:residency-review:'.$review->id;
        $created = $this->store->put($resident, $key, self::RESIDENT_RESIDENCY_DECISION,
            $status === ResidencyStatus::Approved ? 'success' : ($status === ResidencyStatus::Pending ? 'status_update' : 'important_status'),
            self::DECISION_TITLES[$status->value], self::DECISION_MESSAGES[$status->value],
            ['decision' => $status->value, 'office_message' => $review->resident_message,
                'fields' => array_map(fn (ResidencyCorrectionField $field) => $field->label(), $review->correctionFields())], important: true);
        if ($created) {
            $this->store->supersede($resident, [self::RESIDENT_RESIDENCY_DECISION], $key);
            $this->emails->residencyDecision($resident, $review);
        }
    }

    /** ResidencyProfileChanges moved an Approved resident back to Pending after an identity edit. */
    public function profileReset(User $resident): void
    {
        $this->guard($resident);
        $key = 'account:residency-reset:'.$resident->id.':'.$resident->residency_revision;
        $this->store->supersede($resident, [self::RESIDENT_RESIDENCY_DECISION]);
        $this->store->put($resident, $key, self::RESIDENT_RESIDENCY_RESET, 'status_update', 'Residency Back in Review',
            'You changed your profile, so your residency is back in review. You can still track your existing requests.');
        $this->toAdmins($resident, $key, 'Residency Review Needed', $resident->name.' changed their profile and is waiting for residency review.');
    }

    /**
     * A resident who already waits for a decision changed their name, birthdate or address. One notice per review
     * round, however often they save, because the open review always shows the latest values.
     */
    public function pendingProfileEdited(User $resident): void
    {
        $this->guard($resident);
        if ($resident->residency_status !== ResidencyStatus::Pending) {
            return;
        }
        $this->toAdmins($resident, 'account:pending-edit:'.$resident->id.':'.(int) $resident->residencyReviews()->max('id'), 'Profile Updated While in Review',
            $resident->name.' updated their profile while waiting for your review. Check the latest details before you decide.', category: 'operational_update');
    }

    /** "Submit for review" after corrections, or "Request review again" after a rejection. */
    public function residencyResubmitted(User $resident, ResidencyResubmission $resubmission): void
    {
        $this->guard($resident);
        $this->store->supersede($resident, [self::RESIDENT_RESIDENCY_DECISION]);
        $again = $resubmission->kind === ResidencyPendingReason::ReviewRequested;
        $this->toAdmins($resident, 'account:resubmitted:'.$resubmission->id, $again ? 'Residency Review Requested Again' : 'Corrected Profile Resubmitted',
            $resident->name.($again ? ' asks the office to review their rejected residency again.' : ' corrected their profile and submitted it for review.'));
    }

    /** An admin deactivated a resident account. Email only: the resident cannot sign in to see an in-app notice. */
    public function deactivated(User $resident): void
    {
        $this->guard($resident);
        $this->emails->accountStatus($resident, false);
    }

    /** An admin reactivated a resident account. */
    public function reactivated(User $resident): void
    {
        $this->guard($resident);
        $this->store->put($resident, 'account:reactivated:'.$resident->id.':'.now('UTC')->format('YmdHisu'), self::RESIDENT_ACCOUNT_REACTIVATED,
            'success', 'Account Reactivated', 'Your account was reactivated. You can sign in and use SmartBarangay again.');
        $this->emails->accountStatus($resident, true);
    }

    /** A resident changed their contact number. Informational: no approval, and the number itself is not included. */
    public function contactUpdated(User $resident): void
    {
        $this->guard($resident);
        $this->toAdmins($resident, 'account:contact-updated:'.$resident->id.':'.now('UTC')->format('YmdHisu'), 'Contact Number Updated',
            $resident->name.' updated their contact number.', self::ADMIN_CONTACT_UPDATED, 'operational_update');
    }

    /** A resident uploaded a new profile photo. Informational: no approval, and no file path is included. */
    public function photoUpdated(User $resident): void
    {
        $this->guard($resident);
        $this->toAdmins($resident, 'account:photo-updated:'.$resident->id.':'.now('UTC')->format('YmdHisu'), 'Profile Photo Updated',
            $resident->name.' updated their profile photo.', self::ADMIN_PHOTO_UPDATED, 'operational_update');
    }

    private function toAdmins(User $resident, string $key, string $title, string $message, string $type = self::ADMIN_RESIDENT_REVIEW, string $category = 'action_required'): void
    {
        $this->store->eachAdmin(fn (User $admin) => $this->store->put($admin, $key, $type, $category, $title, $message,
            ['resident_user_id' => $resident->id]));
    }

    private function guard(User $resident): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Account notifications must share the authoritative business transaction.');
        }
        if ($resident->role !== UserRole::Resident) {
            throw new LogicException('Account notifications are for resident accounts.');
        }
    }
}
