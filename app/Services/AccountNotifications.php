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
 * Notifications tungkol sa account at residency, sine-save ng NotificationStore sa loob ng parehong transaction. Ang
 * residency decisions at pagpalit ng account status ay ini-email din (ResidentEmails, pagkatapos ng commit).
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

    /** Ang title mismo ang nagsasabi ng decision, para alam na bago pa buksan. */
    private const DECISION_TITLES = ['approved' => 'Residency Approved', 'needs_correction' => 'Please Correct Your Profile',
        'rejected' => 'Residency Not Approved', 'pending' => 'Residency Back in Review'];

    public function __construct(private readonly NotificationStore $store, private readonly ResidentEmails $emails) {}

    /** Tapos na ang email verification ng resident at naghihintay ng unang residency review. */
    public function newResidentWaiting(User $resident): void
    {
        $this->guard($resident);
        if ($resident->residency_status !== ResidencyStatus::Pending) {
            return;
        }
        $this->toAdmins($resident, 'account:new-resident:'.$resident->id.':'.$resident->residency_revision,
            'New Resident Account', $resident->name.' created an account and is waiting for residency review.');
    }

    /** Nag-save si admin ng residency decision (UserController::reviewResidency). */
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

    /**
     * Ibinalik ng ResidencyProfileChanges sa Pending ang Approved na resident pagkatapos magpalit ng pangalan o
     * address.
     */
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
     * Nagpalit ng pangalan, birthdate o address ang resident na naghihintay na ng decision. Isang notice lang bawat
     * review round kahit ilang beses mag-save, dahil laging pinakabagong values ang nasa review.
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

    /** "Submit for review" pagkatapos mag-ayos, o "Request review again" pagkatapos ma-reject. */
    public function residencyResubmitted(User $resident, ResidencyResubmission $resubmission): void
    {
        $this->guard($resident);
        $this->store->supersede($resident, [self::RESIDENT_RESIDENCY_DECISION]);
        $again = $resubmission->kind === ResidencyPendingReason::ReviewRequested;
        $this->toAdmins($resident, 'account:resubmitted:'.$resubmission->id, $again ? 'Residency Review Requested Again' : 'Corrected Profile Resubmitted',
            $resident->name.($again ? ' asks the office to review their rejected residency again.' : ' corrected their profile and submitted it for review.'));
    }

    /**
     * Dine-deactivate ni admin ang resident account. Email lang, dahil hindi na makakapag-sign in ang resident para
     * makita ang notice.
     */
    public function deactivated(User $resident): void
    {
        $this->guard($resident);
        $this->emails->accountStatus($resident, false);
    }

    /** In-activate ulit ni admin ang resident account. */
    public function reactivated(User $resident): void
    {
        $this->guard($resident);
        $this->store->put($resident, 'account:reactivated:'.$resident->id.':'.now('UTC')->format('YmdHisu'), self::RESIDENT_ACCOUNT_REACTIVATED,
            'success', 'Account Reactivated', 'Your account was reactivated. You can sign in and use SmartBarangay again.');
        $this->emails->accountStatus($resident, true);
    }

    /** Nagpalit ng contact number ang resident. Pang-info lang: walang approval at hindi kasama ang number. */
    public function contactUpdated(User $resident): void
    {
        $this->guard($resident);
        $this->toAdmins($resident, 'account:contact-updated:'.$resident->id.':'.now('UTC')->format('YmdHisu'), 'Contact Number Updated',
            $resident->name.' updated their contact number.', self::ADMIN_CONTACT_UPDATED, 'operational_update');
    }

    /** Nag-upload ng bagong profile photo ang resident. Pang-info lang: walang approval at walang file path. */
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
