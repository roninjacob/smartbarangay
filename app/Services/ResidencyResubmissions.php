<?php

namespace App\Services;

use App\Enums\ResidencyPendingReason;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\ResidencyResubmission;
use App\Models\ResidencyReview;
use App\Models\User;
use App\Support\ActivityEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The resident's answer to a residency decision. "Submit for review" (after corrections were requested) and
 * "Request review again" (after a rejection) both return the residency to Pending with a recorded reason.
 *
 * Spam limit: each decision can be answered once, because answering changes the status. A rejected resident also
 * waits 24 hours after the previous request: the office already said no, so a same-day repeat rarely adds anything.
 * Corrections have no extra wait, because there the office itself is waiting for the answer.
 */
class ResidencyResubmissions
{
    public const REVIEW_AGAIN_HOURS = 24;

    public function __construct(private readonly ResidencyProfileChanges $changes, private readonly AccountNotifications $notifications,
        private readonly ActivityRecorder $activity) {}

    /** Why "Request review again" has to wait, or null when it is available. */
    public function waitMessage(User $resident): ?string
    {
        if ($resident->residency_status !== ResidencyStatus::Rejected) {
            return null;
        }
        $available = $resident->residencyResubmissions()->latest('id')->first()?->submitted_at->addHours(self::REVIEW_AGAIN_HOURS);

        return $available?->isFuture()
            ? 'You can request another review after '.$available->timezone('Asia/Manila')->format('M j, Y, g:i A').'.' : null;
    }

    public function submit(User $user, ?string $note): ResidencyResubmission
    {
        return DB::transaction(function () use ($user, $note) {
            $resident = app(AccountEligibility::class)->lock($user, UserRole::Resident);
            $rejected = $resident->residency_status === ResidencyStatus::Rejected;
            if (! $rejected && $resident->residency_status !== ResidencyStatus::NeedsCorrection) {
                $this->reject('Your profile is not waiting for your corrections. Reload the page to see its latest status.');
            }
            if ($wait = $this->waitMessage($resident)) {
                $this->reject($wait);
            }
            $review = $resident->latestResidencyReview();
            if ($rejected && blank($note)) {
                $this->reject('Write a short note that tells the office why it should review your residency again.');
            }
            if (! $rejected && blank($note) && $this->changes->sinceReview($resident, $review) === []) {
                $this->reject('You have not changed anything yet. Correct your profile first, or write a note that explains why it is already correct.');
            }
            $resubmission = (new ResidencyResubmission)->forceFill(['user_id' => $resident->id, 'residency_review_id' => $review?->id,
                'kind' => $rejected ? ResidencyPendingReason::ReviewRequested : ResidencyPendingReason::Resubmitted,
                'note' => $note, 'submitted_at' => now('UTC')]);
            $resubmission->save();
            $from = $resident->residency_status;
            $resident->forceFill(['residency_status' => ResidencyStatus::Pending, 'residency_revision' => $resident->residency_revision + 1,
                'residency_reviewed_by' => null, 'residency_reviewed_at' => null])->save();
            $this->activity->record(ActivityEvents::RESIDENCY_RESUBMITTED, $resident->id, $resident->id,
                ['residency_status' => $from->value], ['residency_status' => ResidencyStatus::Pending->value]);
            $this->notifications->residencyResubmitted($resident, $resubmission);

            return $resubmission;
        });
    }

    /** The decision the resident is answering now, or whose answer the office is reading. */
    public function openReview(User $resident): ?ResidencyReview
    {
        return in_array($resident->residency_status, [ResidencyStatus::NeedsCorrection, ResidencyStatus::Rejected], true)
            || $resident->pendingReason()?->isResubmission() ? $resident->latestResidencyReview() : null;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['note' => $message]);
    }
}
