<?php

namespace App\Services;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\ResidencyReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Account and residency notifications. Same notifications table, recipient/event_key uniqueness and
 * "inside the business transaction" rule as ReservationNotifications. Never sends email.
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
        'needs_correction' => 'The barangay office asked you to correct your profile. Open your profile to see the message.',
        'rejected' => 'Your residency in Barangay Calayo was not approved. Open your profile to see the message from the office.',
        'pending' => 'Your residency is back in review.',
    ];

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
        $this->persist($resident, 'account:residency-review:'.$review->id, self::RESIDENT_RESIDENCY_DECISION,
            $status === ResidencyStatus::Approved ? 'success' : ($status === ResidencyStatus::Pending ? 'status_update' : 'important_status'),
            'Residency Review', self::DECISION_MESSAGES[$status->value], []);
    }

    /** ResidencyProfileChanges moved an Approved resident back to Pending after an identity edit. */
    public function profileReset(User $resident): void
    {
        $this->guard($resident);
        $key = 'account:residency-reset:'.$resident->id.':'.$resident->residency_revision;
        $this->persist($resident, $key, self::RESIDENT_RESIDENCY_RESET, 'status_update', 'Residency Back in Review',
            'You changed your profile, so your residency is back in review. You can still track your existing requests.', []);
        $this->toAdmins($resident, $key, 'Residency Review Needed', $resident->name.' changed their profile and is waiting for residency review.');
    }

    /** An admin reactivated a resident account. Deactivation sends nothing (the resident cannot sign in). */
    public function reactivated(User $resident): void
    {
        $this->guard($resident);
        $this->persist($resident, 'account:reactivated:'.$resident->id.':'.now('UTC')->format('YmdHisu'), self::RESIDENT_ACCOUNT_REACTIVATED,
            'success', 'Account Reactivated', 'Your account was reactivated. You can sign in and use SmartBarangay again.', []);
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
        User::notifiableAdmins()
            ->chunkById(100, function ($admins) use ($resident, $key, $title, $message, $type, $category) {
                foreach ($admins as $admin) {
                    $this->persist($admin, $key, $type, $category, $title, $message,
                        ['resident_user_id' => $resident->id]);
                }
            });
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

    private function persist(User $recipient, string $key, string $type, string $category, string $title, string $message, array $context): void
    {
        $recipient->notifications()->firstOrCreate(['event_key' => $key], [
            'id' => (string) Str::uuid(), 'type' => $type,
            'data' => [...$context, 'category' => $category, 'title' => $title, 'message' => $message],
            'read_at' => null,
        ]);
    }
}
