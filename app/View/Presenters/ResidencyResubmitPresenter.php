<?php

namespace App\View\Presenters;

use App\Enums\ResidencyStatus;

/** The resident's answer to a decision on the profile page: "Submit for review" or "Request review again". */
final class ResidencyResubmitPresenter
{
    /** @param  list<string>  $changed  labels of the fields changed since the decision */
    public function __construct(private readonly ResidencyStatus $status, private readonly array $changed, private readonly ?string $wait) {}

    public function isRejected(): bool
    {
        return $this->status === ResidencyStatus::Rejected;
    }

    public function title(): string
    {
        return $this->isRejected() ? 'Ask for another review' : 'Finished correcting?';
    }

    public function text(): string
    {
        return $this->isRejected()
            ? 'If you think the decision is a mistake, tell the office why. You can ask again once every 24 hours.'
            : 'Save your corrections in the sections below first. Then submit your profile so the office can review it again.';
    }

    public function changedText(): string
    {
        return $this->changed === [] ? 'You have not changed anything yet.' : 'Saved changes: '.implode(', ', $this->changed).'.';
    }

    public function noteLabel(): string
    {
        return $this->isRejected() ? 'Why should the office review your residency again?' : 'Note to the office';
    }

    public function action(): string
    {
        return $this->isRejected() ? 'Request review again' : 'Submit for review';
    }

    /** Why the form is not available yet, or null. */
    public function wait(): ?string
    {
        return $this->wait;
    }
}
