<?php

namespace App\View\Presenters;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Models\CheckinLog;
use App\Models\Reservation;
use App\Services\GeneratedReservationDocuments;
use App\Services\ReservationTransitions;
use App\Support\ServiceFee;
use Carbon\CarbonInterface;

/**
 * Display data ng request details page ni admin: header, iisang main action, pickup checklist at "More actions". Galing
 * sa values na nakuwenta na ng controller gamit ang server rules (check-in, bayad, certificate, completion); walang
 * query at walang bagong desisyon dito. Bawat link ay papunta lang sa existing na form o page na chine-check ulit ng
 * server.
 */
final class ReservationDetailPresenter
{
    /** @var list<array{title: string, state: string, note?: string, action?: array{label: string, href?: string}, reason?: ?string}>|null */
    private ?array $steps = null;

    /**
     * @param  array{available: bool, can_print: bool, message: string, print_block?: ?string}  $certificateState
     */
    public function __construct(
        private readonly Reservation $reservation,
        private readonly ?CheckinLog $checkin,
        private readonly bool $checkinVerified,
        private readonly PaymentStatus $paymentStatus,
        private readonly ?string $paymentBlockReason,
        private readonly ?string $completionBlockReason,
        private readonly array $certificateState,
        private readonly ?string $finalizeBlock,
        private readonly bool $canGenerateCertificate,
        private readonly ?string $markMissedBlock,
        private readonly ?string $officeCancelBlock,
        private readonly ?string $closeBlock,
        private readonly bool $closedWithoutRelease,
        private readonly bool $markedMissed = false,
        private readonly ?string $progressBlock = null,
    ) {}

    public function status(): ReservationStatus
    {
        return $this->reservation->status;
    }

    public function residentName(): string
    {
        return $this->reservation->submitted_name;
    }

    /** Kasalukuyang pangalan ng account, kapag pinalitan ito ng resident pagkatapos mag-submit. */
    public function renamedTo(): ?string
    {
        return $this->reservation->renamed_to;
    }

    /** Petsa na na-reject ang residency ng resident, habang bukas pa ang request; kung hindi, null. */
    public function residencyRejectedOn(): ?string
    {
        $resident = $this->reservation->user;

        return $resident->residency_status === ResidencyStatus::Rejected && in_array($this->reservation->status, ReservationStatus::occupyingStatuses(), true)
            ? ($resident->residency_reviewed_at?->timezone('Asia/Manila')->format('F j, Y') ?? 'an earlier date') : null;
    }

    public function residentDeactivated(): bool
    {
        return ! $this->reservation->user->is_active;
    }

    public function contact(): ?string
    {
        return $this->reservation->resident_snapshot
            ? ($this->reservation->resident_snapshot['resident_contact'] ?? null) : $this->reservation->user->contact_number;
    }

    public function fee(): string
    {
        return ServiceFee::format($this->reservation->fee_snapshot);
    }

    /** "Request #1042 · Submitted Dec 1, 2026" para sa header. */
    public function headerMeta(): string
    {
        return 'Request #'.$this->reservation->id.' · Submitted '.$this->reservation->created_at->timezone('Asia/Manila')->format('M j, Y');
    }

    public function currentTask(): string
    {
        if ($this->progressBlock) {
            return $this->progressBlock === ReservationTransitions::CANCELLATION_PENDING
                ? 'The resident asked to cancel this request.' : 'Check the certificate before inviting the resident to the hall.';
        }

        return match ($this->status()) {
            ReservationStatus::Pending => $this->reservation->needsCorrection() ? 'Returned to the resident. Wait for their correction, or continue the review yourself.'
                : 'Review the submitted requirements, then move this request to Under Review.',
            ReservationStatus::UnderReview => 'Check the recorded information and supporting files before approving or rejecting.',
            ReservationStatus::Approved => 'Mark Ready for Pickup when the resident can come. If payment is required before printing, collect it at the hall after check-in.',
            ReservationStatus::ReadyForPickup => 'At the hall, follow these steps in order.',
            ReservationStatus::Cancelled => $this->closedWithoutRelease
                ? 'This request was closed without release. Its QR ticket and certificate cannot be used.'
                    .($this->reservation->payment ? ' The payment record is kept; the barangay office handles any refund manually.' : '')
                : 'This request is closed. Its recorded information remains available.',
            default => 'This request is closed. Its recorded information remains available.',
        };
    }

    /**
     * Iisang main action para sa kasalukuyang step, o null kapag wala nang gagawin (sarado na, o naka-lock ang lahat ng
     * pickup step).
     *
     * @return array{label: string, href: string}|null
     */
    public function mainAction(): ?array
    {
        if ($this->progressBlock) {
            return $this->progressBlock === ReservationTransitions::CANCELLATION_PENDING
                ? ['label' => 'Review cancellation', 'href' => '#followup-heading']
                : ['label' => 'Check certificate', 'href' => '#certificate-heading'];
        }

        return match ($this->status()) {
            ReservationStatus::Pending => ['label' => 'Start review', 'href' => '#process-heading'],
            ReservationStatus::UnderReview => ['label' => 'Approve request', 'href' => '#process-heading'],
            ReservationStatus::Approved => ['label' => 'Mark Ready for Pickup', 'href' => '#process-heading'],
            ReservationStatus::ReadyForPickup => $this->nextPickupAction(),
            default => null,
        };
    }

    /** Status choices sa processing form. May sariling form ang Reject sa "More actions". */
    public function transitions(): array
    {
        return array_values(array_filter($this->status()->allowedTransitions(), fn (ReservationStatus $next) => $next !== ReservationStatus::Rejected));
    }

    public function canReject(): bool
    {
        return in_array(ReservationStatus::Rejected, $this->status()->allowedTransitions(), true);
    }

    /** Title ng "Reopen request" card. */
    public function reopenTitle(): string
    {
        return match (true) {
            $this->status() === ReservationStatus::Rejected => 'Rejected by mistake?',
            $this->markedMissed => 'Did the resident come after all?',
            default => 'Closed by mistake?',
        };
    }

    public function canMarkMissed(): bool
    {
        return $this->markMissedBlock === null;
    }

    /** Kung bakit wala ang Mark as missed, ipinapakita lang habang Ready for Pickup. */
    public function markMissedNote(): ?string
    {
        return $this->markMissedBlock !== null && $this->status() === ReservationStatus::ReadyForPickup ? $this->markMissedBlock : null;
    }

    public function canOfficeCancel(): bool
    {
        return $this->officeCancelBlock === null;
    }

    /** Kung bakit wala ang Cancel by office, para lang sa Approved at Ready for Pickup. */
    public function officeCancelNote(): ?string
    {
        return $this->officeCancelBlock !== null && in_array($this->status(), [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true)
            ? $this->officeCancelBlock : null;
    }

    public function canCloseWithoutRelease(): bool
    {
        return $this->closeBlock === null;
    }

    public function closedWithoutRelease(): bool
    {
        return $this->closedWithoutRelease;
    }

    public function hasMoreActions(): bool
    {
        return $this->canReject() || $this->canMarkMissed() || $this->markMissedNote() !== null
            || $this->canOfficeCancel() || $this->officeCancelNote() !== null || $this->canCloseWithoutRelease();
    }

    public function paymentLabel(): string
    {
        return $this->paymentStatus->label();
    }

    /** @return array{label: string, tone: string, icon: string, note: ?string}|null */
    public function pickupPlan(): ?array
    {
        return in_array($this->status(), [ReservationStatus::Approved, ReservationStatus::ReadyForPickup], true) && $this->checkin === null
            ? PickupPlanSummary::for($this->reservation) : null;
    }

    /** Nasa counter ang resident at kailangan pang i-print ang certificate. */
    public function canPrintAtCounter(): bool
    {
        return $this->printsAtCounter() && $this->finalizeBlock === null && ($this->canGenerateCertificate || $this->certificateState['can_print']);
    }

    public function counterPrintLock(): ?string
    {
        return $this->printsAtCounter() ? $this->friendly($this->finalizeBlock) : null;
    }

    private function printsAtCounter(): bool
    {
        return $this->checkin !== null && $this->status() === ReservationStatus::ReadyForPickup && $this->reservation->document?->printed_at === null;
    }

    /** "Step 2 of 4. You can print before or after check-in." */
    public function pickupProgress(): string
    {
        $steps = $this->pickupSteps();
        $open = collect($steps)->search(fn (array $step) => $step['state'] !== 'done');

        return $open === false
            ? 'All '.count($steps).' steps are done.'
            : 'Step '.($open + 1).' of '.count($steps).'. You can print before or after check-in.';
    }

    /**
     * Pickup checklist (Ready for Pickup): Check-in -> Payment -> Print -> Complete. Bawat step ay done, next, waiting
     * (bukas pero may nauuna) o locked na may reason galing sa server.
     */
    public function pickupSteps(): array
    {
        return $this->steps ??= $this->buildSteps();
    }

    private function nextPickupAction(): ?array
    {
        foreach ($this->pickupSteps() as $i => $step) {
            if ($step['state'] === 'next' && isset($step['action']['href'])) {
                $label = match ($i) {
                    1 => 'Record payment '.$this->fee(),
                    2 => 'Print certificate',
                    3 => 'Mark as Completed',
                    default => $step['action']['label'],
                };

                return ['label' => $label, 'href' => $step['action']['href']];
            }
        }

        return null;
    }

    private function buildSteps(): array
    {
        $reservation = $this->reservation;
        $checkedIn = $this->checkin !== null;
        $paymentFree = in_array($this->paymentStatus, [PaymentStatus::NoPaymentRequired, PaymentStatus::FeeNotRecorded], true);
        $document = $reservation->document;
        $state = $this->certificateState;

        $steps = [];
        $steps[] = $checkedIn
            ? ['title' => 'Scan QR & check in', 'state' => 'done', 'note' => 'Checked in '.$this->at($this->checkin->verified_at).' by '.($this->checkin->verifier?->name ?? 'Former account').'.']
            : ['title' => 'Scan QR & check in', 'state' => 'next',
                'action' => ['href' => '#checkin-heading', 'label' => $this->checkinVerified ? 'Go to check-in' : 'Scan QR & check in']];

        $paymentTitle = $paymentFree ? 'Record payment' : 'Record payment ('.$this->fee().' received)';
        $steps[] = match (true) {
            $paymentFree => ['title' => $paymentTitle, 'state' => 'done', 'note' => $this->paymentStatus === PaymentStatus::FeeNotRecorded ? 'No fee recorded for this historical request.' : 'No payment needed.'],
            $this->paymentStatus === PaymentStatus::Paid => ['title' => $paymentTitle, 'state' => 'done',
                'note' => 'Paid '.$this->at($reservation->payment->paid_at).' by '.($reservation->payment->recorder?->name ?? 'Former account').'.'],
            $this->paymentStatus === PaymentStatus::IntegrityIssue => ['title' => $paymentTitle, 'state' => 'locked',
                'action' => ['label' => 'Record payment'], 'reason' => $this->paymentBlockReason],
            ! $checkedIn => ['title' => $paymentTitle, 'state' => 'locked', 'action' => ['label' => 'Record payment'], 'reason' => 'Check in the resident first.'],
            default => ['title' => $paymentTitle, 'state' => 'next', 'action' => ['href' => '#payment-heading', 'label' => 'Go to payment']],
        };

        // Hindi hinihintay ng printing ang naunang steps; lock lang (pay first, payment details, officials) ang
        // pumipigil.
        $printBlock = $state['print_block'] ?? null;
        $steps[] = match (true) {
            $document && $state['available'] && $state['can_print'] && $document->printed_at === null => ['title' => 'Print certificate', 'state' => 'next',
                'action' => ['href' => '#certificate-heading', 'label' => 'Print now', 'print' => true]],
            $document && $state['available'] && $state['can_print'] => ['title' => 'Print certificate', 'state' => 'done',
                'note' => 'Printed '.$this->at($document->printed_at).' by '.($document->printer?->name ?? 'Former Admin').'. You can print it again.',
                'action' => ['href' => route('admin.reservations.document.print', $reservation), 'label' => 'Print Certificate']],
            $document && ! $state['available'] => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'], 'reason' => $state['message']],
            (bool) $document => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'], 'reason' => $this->friendly($printBlock)],
            $this->finalizeBlock !== null => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'], 'reason' => $this->friendly($this->finalizeBlock),
                'link' => GeneratedReservationDocuments::needsOfficials($this->finalizeBlock)
                    ? ['href' => route('admin.settings.edit').'#barangay-officials', 'label' => 'Open Barangay officials'] : null],
            $this->canGenerateCertificate => ['title' => 'Print certificate', 'state' => 'next',
                'action' => ['href' => '#certificate-heading', 'label' => 'Print now', 'print' => true]],
            default => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'],
                'reason' => 'A certificate cannot be generated for this request. See the Certificate section.'],
        };

        $steps[] = $this->completionBlockReason
            ? ['title' => 'Mark as completed', 'state' => 'locked', 'action' => ['label' => 'Mark as completed'], 'reason' => $this->friendly($this->completionBlockReason)]
            : ['title' => 'Mark as completed', 'state' => 'next', 'action' => ['href' => '#next-status', 'label' => 'Go to completion']];

        // Ang unang hindi pa tapos na step lang ang "Next"; naghihintay ang mga kasunod.
        $seenNext = false;
        foreach ($steps as $i => $step) {
            if ($step['state'] === 'next') {
                if ($seenNext) {
                    $steps[$i]['state'] = 'waiting';
                }
                $seenNext = true;
            }
        }

        return $steps;
    }

    /** @param  array<string, mixed>  $activity  One entry of ReservationActivityTimeline. */
    public function activityIcon(array $activity): string
    {
        return $activity['to_status']?->icon() ?? match ($activity['type']) {
            'submitted' => 'document',
            'qr_issued' => 'qr',
            'document_finalized' => 'document',
            'document_printed' => 'print',
            'document_voided' => 'ban',
            'pickup_day' => 'calendar',
            'checked_in' => 'pin',
            'payment_recorded' => 'cash',
            'payment_voided' => 'ban',
            'details_corrected', 'request_edited' => 'edit',
            default => 'history',
        };
    }

    /**
     * Ang status na ang kulay ang gagamitin ng entry.
     *
     * @param  array<string, mixed>  $activity
     */
    public function activityTone(array $activity): string
    {
        return ($activity['to_status'] ?? match ($activity['type']) {
            'submitted' => ReservationStatus::Pending,
            'payment_recorded' => ReservationStatus::Completed,
            'checked_in' => ReservationStatus::ReadyForPickup,
            default => ReservationStatus::Approved,
        })->value;
    }

    private function friendly(?string $reason): ?string
    {
        return match ($reason) {
            ReservationTransitions::CHECKIN_REQUIRED => 'Check in the resident first.',
            'Payment must be recorded before this paid reservation can be completed.' => 'Record the payment first.',
            default => $reason,
        };
    }

    private function at(?CarbonInterface $time): ?string
    {
        return $time?->timezone('Asia/Manila')->format('M j, Y, g:i A');
    }
}
