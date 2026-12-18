<?php

namespace App\View\Presenters;

use App\Enums\ResidencyCorrectionField;
use App\Enums\ResidencyPendingReason;
use App\Enums\ResidencyStatus;
use App\Models\Reservation;
use App\Models\ResidencyResubmission;
use App\Models\ResidencyReview;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Residency sa resident page ni admin: kasalukuyang status, ano ang nagbago, at bawat decision kasama ang epekto.
 * Walang query.
 */
final class ResidencyReviewPresenter
{
    /**
     * @param  ?ResidencyReview  $openReview  the correction request or rejection the resident is answering
     * @param  array<string, array{0: ?string, 1: ?string}>  $changes  label => [value then, value now]
     * @param  Collection<int, Reservation>  $activeRequests  with their service
     */
    public function __construct(
        private readonly User $resident,
        private readonly ?ResidencyPendingReason $reason,
        private readonly ?ResidencyReview $openReview,
        private readonly array $changes,
        private readonly ?ResidencyResubmission $resubmission,
        private readonly ?ResidencyReview $latestReview,
        private readonly Collection $activeRequests,
    ) {}

    /** Naghihintay ng decision ang resident: nasa review box sa taas ang form. */
    public function isWaiting(): bool
    {
        return $this->reason !== null;
    }

    public function reason(): ?ResidencyPendingReason
    {
        return $this->reason;
    }

    public function reasonText(): string
    {
        return match ($this->reason) {
            ResidencyPendingReason::Changed => 'Changed since last approval',
            ResidencyPendingReason::Resubmitted => 'The resident answered the correction request'.$this->sentAt().'.',
            ResidencyPendingReason::ReviewRequested => 'The resident asked for another review after the rejection'.$this->sentAt().'.',
            default => 'New account: this resident has not been reviewed before.',
        };
    }

    /** "What changed" panel: pagkatapos ng approval, pagpapaayos o rejection. */
    public function showsChanges(): bool
    {
        return $this->openReview !== null || $this->reason === ResidencyPendingReason::Changed;
    }

    public function changesTitle(): string
    {
        return match ($this->openReview?->to_status) {
            ResidencyStatus::NeedsCorrection => 'What changed since the correction request',
            ResidencyStatus::Rejected => 'What changed since the rejection',
            default => 'What changed since the last approval',
        };
    }

    /** @return list<array{label: string, old: string, new: string}> */
    public function changes(): array
    {
        return array_map(fn (string $label, array $values) => ['label' => $label, 'old' => $values[0] ?: 'Not provided', 'new' => $values[1] ?: 'Not provided'],
            array_keys($this->changes), $this->changes);
    }

    public function noChangesText(): string
    {
        return match (true) {
            $this->openReview === null => 'No field changes are recorded since the last approval.',
            $this->resubmission !== null => 'The resident did not change any profile field. Read their note below.',
            default => 'The resident has not changed anything yet.',
        };
    }

    /** @return list<string> What the office asked to correct. */
    public function requestedFields(): array
    {
        return array_map(fn (ResidencyCorrectionField $field) => $field->label(), $this->openReview?->correctionFields() ?? []);
    }

    public function officeMessage(): ?string
    {
        return $this->openReview?->resident_message;
    }

    public function residentNote(): ?string
    {
        return $this->resubmission?->note;
    }

    /** @return array{status: ResidencyStatus, text: string, meta: ?string} The always visible current status. */
    public function current(): array
    {
        $status = $this->resident->residency_status;

        return ['status' => $status, 'text' => match ($status) {
            ResidencyStatus::Approved => 'Can submit document requests.',
            ResidencyStatus::Pending => 'Cannot submit new requests until the office decides.',
            ResidencyStatus::NeedsCorrection => 'Waiting for the resident to correct the profile and submit it for review.',
            ResidencyStatus::Rejected => 'Cannot submit new requests.'.($this->activeRequests->isNotEmpty() ? ' '.$this->activeCount().' still open.' : ''),
        }, 'meta' => $this->latestReview?->to_status === $status
            ? 'Decided '.$this->at($this->latestReview->reviewed_at).' by '.($this->latestReview->reviewer?->name ?? 'a former account') : null];
    }

    /** Heading ng pinakabagong history row: "Current" habang ito pa ang status ng resident. */
    public function newestLabel(): string
    {
        return $this->latestReview?->to_status === $this->resident->residency_status ? 'Current' : 'Latest decision';
    }

    /**
     * Tatlong decision kasama ang epekto sa confirm dialog. Hindi kasama ang kasalukuyang status, dahil tinatanggihan
     * ng server ang parehong decision nang dalawang beses.
     *
     * @return list<array{value: string, label: string, short: string, icon: string, tone: string, title: string, detail: string, confirm: string}>
     */
    public function decisions(): array
    {
        $name = $this->resident->name;
        $visible = "\n\nYour message is visible to the resident. Please keep it formal and clear.";
        $active = $this->activeRequests->isEmpty() ? '' : "\n\nActive requests: ".$this->activeCount().' ('.$this->activeList().').';
        $decisions = [
            ['value' => ResidencyStatus::Approved, 'short' => 'Approve', 'tone' => 'primary', 'title' => 'Approve the residency of '.$name.'?',
                'detail' => 'They can submit new document requests right away and are told by notification and email.'.$active.$visible, 'confirm' => 'Approve residency'],
            ['value' => ResidencyStatus::NeedsCorrection, 'short' => 'Ask for corrections', 'tone' => 'primary', 'title' => 'Ask '.$name.' to correct their profile?',
                'detail' => 'They cannot submit new requests until you approve the corrected profile. They see the fields you ticked and your message.'
                    .($active === '' ? '' : $active.' They stay open.').$visible, 'confirm' => 'Send correction request'],
            ['value' => ResidencyStatus::Rejected, 'short' => 'Reject', 'tone' => 'danger', 'title' => 'Reject '.$name.'?',
                'detail' => 'They will not be able to submit new requests.'
                    .($active === '' ? '' : $active.' They stay open; review them after saving.').$visible, 'confirm' => 'Reject residency'],
        ];

        return array_values(array_map(fn (array $decision) => [...$decision, 'value' => $decision['value']->value, 'label' => $decision['value']->label(),
            'icon' => $decision['value']->icon()], array_filter($decisions, fn (array $decision) => $decision['value'] !== $this->resident->residency_status)));
    }

    /** @return list<ResidencyCorrectionField> */
    public function correctionFields(): array
    {
        return ResidencyCorrectionField::cases();
    }

    private function activeCount(): string
    {
        $count = $this->activeRequests->count();

        return $count.' '.($count === 1 ? 'request' : 'requests');
    }

    private function activeList(): string
    {
        return $this->activeRequests->map(fn (Reservation $reservation) => $reservation->service->name.' #'.$reservation->id.', '.$reservation->status->label())->implode('; ');
    }

    private function sentAt(): string
    {
        return $this->resubmission ? ' on '.$this->at($this->resubmission->submitted_at) : '';
    }

    private function at(CarbonImmutable $time): string
    {
        return $time->timezone('Asia/Manila')->format('M j, Y, g:i A');
    }
}
