<?php

namespace App\View\Presenters;

use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Support\PickupWording;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Request details para sa Resident: iisang next action, status timeline, appointment, fee at bayad. Galing sa na-load
 * na reservation at history na nakikita ng resident; walang query.
 */
final class ResidentRequestPresenter
{
    private const TODO_HINTS = [
        'under_review' => 'The office checks your request and files.',
        'approved' => 'You get a QR ticket.',
        'ready_for_pickup' => 'Come with your QR ticket and a valid ID.',
        'completed' => 'Your document is released.',
    ];

    public function __construct(
        private readonly Reservation $reservation,
        private readonly LengthAwarePaginator $histories,
        private readonly PaymentStatus $paymentStatus,
    ) {}

    public function status(): ReservationStatus
    {
        return $this->reservation->status;
    }

    /** "What this means". Sa ready na document, sinasabi rin kung kailan pupunta. */
    public function meaning(): string
    {
        return ResidentRequestCopy::meaning($this->reservation);
    }

    /** Pinapabayad muna ng office ang resident bago mag-print. Sinasabi lang habang may babayaran pa. */
    public function payFirstNote(): ?string
    {
        return $this->paymentStatus === PaymentStatus::Unpaid && $this->reservation->user->pay_first_before_printing
            && in_array($this->reservation->status, ReservationStatus::occupyingStatuses(), true) ? PickupWording::PAY_FIRST : null;
    }

    public function nextStep(): string
    {
        return ResidentRequestCopy::nextStepFor($this->reservation);
    }

    /**
     * Iisang main action ng header, kung saan lang puwede ngayon ang resident: buksan ang QR ticket, i-cancel ang
     * Pending, mag-book again ng na-cancel, o magsimula ulit pagkatapos ma-reject.
     */
    public function nextAction(): ?array
    {
        $status = $this->reservation->status;
        if ($this->reservation->qrTicket && $status->canDisplayQrTicket()) {
            return ['label' => $status === ReservationStatus::Completed ? 'View historical QR ticket' : 'Show QR ticket', 'icon' => 'qr',
                'href' => route('resident.qr-tickets.show', $this->reservation->qrTicket), 'tone' => 'primary'];
        }
        if ($this->reservation->needsCorrection()) {
            return ['label' => 'Correct my request', 'icon' => 'edit', 'href' => route('resident.reservations.edit', $this->reservation), 'tone' => 'primary'];
        }
        if ($status->canBeCancelledByResident()) {
            return ['label' => 'Cancel request', 'icon' => 'x-circle', 'href' => '#cancel-request', 'tone' => 'danger'];
        }
        if ($status === ReservationStatus::Cancelled) {
            return ['label' => 'Book again', 'icon' => 'refresh', 'href' => route('resident.reservations.book-again', $this->reservation), 'tone' => 'primary'];
        }
        if ($status === ReservationStatus::Rejected) {
            return ['label' => 'Start a new request', 'icon' => 'plus', 'href' => route('resident.reservations.create'), 'tone' => 'secondary'];
        }

        return null;
    }

    /** Walang document preview ang saradong request (rejected, cancelled, missed); tinatanggihan din ito ng server. */
    public function canPreviewDocument(): bool
    {
        return $this->reservation->document_template_snapshot
            && ! in_array($this->reservation->status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true);
    }

    /** Ilang step na ang tapos sa normal na flow, para sa progress bar; null kapag umalis na sa flow. */
    public function progress(): ?int
    {
        return ResidentRequestCopy::progress($this->reservation->status);
    }

    public function flowLength(): int
    {
        return count(ResidentRequestCopy::FLOW);
    }

    public function session(): string
    {
        return ResidentRequestCopy::session($this->reservation->appointment);
    }

    public function fee(): string
    {
        return ResidentRequestCopy::fee($this->reservation->fee_snapshot);
    }

    /** Kulay ng badge ng payment status (green paid, gold babayaran, red problema, grey iba pa). */
    public function paymentTone(): string
    {
        return match ($this->paymentStatus) {
            PaymentStatus::Paid => 'is-done',
            PaymentStatus::Unpaid => 'is-due',
            PaymentStatus::IntegrityIssue => 'is-problem',
            default => 'is-muted',
        };
    }

    /**
     * Timeline rows, pinakaluma muna: ang submission (unang page lang), bawat naka-record na palit kasama ang messages
     * para sa resident, tapos ang susunod na steps (huling page lang, habang nasa flow).
     *
     * @return list<array{state: string, step?: bool, title: string, status: ?ReservationStatus, from: ?ReservationStatus, time: mixed, messages: list<string>, hint: ?string}>
     */
    public function timeline(): array
    {
        $rows = [];
        if ($this->histories->currentPage() === 1) {
            $rows[] = ['state' => 'done', 'title' => 'Request submitted', 'status' => ReservationStatus::Pending, 'from' => null,
                'time' => $this->reservation->created_at, 'messages' => [], 'hint' => null];
        }
        foreach ($this->histories as $history) {
            $rows[] = ['state' => 'done', 'title' => $this->changeTitle($history), 'status' => $history->to_status, 'from' => $history->from_status,
                'time' => $history->changed_at, 'hint' => null, 'messages' => array_values(array_filter([
                    $history->resident_message ? $this->messageLabel($history).$history->resident_message : null,
                    $history->cancellation_reason ? 'Your cancellation reason: '.$history->cancellation_reason : null,
                ]))];
        }
        if (! $this->onLastPage() || $rows === []) {
            return $rows;
        }
        $done = $this->progress();
        $rows[array_key_last($rows)]['state'] = 'current';
        // Request na nasa normal na flow lang ang may "current step".
        $rows[array_key_last($rows)]['step'] = $done !== null;
        if ($done !== null) {
            foreach (array_slice(ResidentRequestCopy::FLOW, $done) as $status) {
                $rows[] = ['state' => 'todo', 'title' => $status->label(), 'status' => null, 'from' => null, 'time' => null,
                    'messages' => [], 'hint' => self::TODO_HINTS[$status->value]];
            }
        }

        return $rows;
    }

    private function changeTitle(ReservationStatusHistory $history): string
    {
        return match (true) {
            in_array($history->from_status, [ReservationStatus::Cancelled, ReservationStatus::Rejected], true) => 'Reopened — '.$history->to_status->label(),
            $history->from_status === ReservationStatus::UnderReview && $history->to_status === ReservationStatus::Pending => 'Returned for correction',
            default => $history->to_status->label(),
        };
    }

    /**
     * "Message from the office" para sa rejections, ibinalik na requests at office cancellations; ang ibang office
     * notes (missed, decided cancellation request) ay simpleng note.
     */
    private function messageLabel(ReservationStatusHistory $history): string
    {
        $official = in_array($history->to_status, [ReservationStatus::Rejected, ReservationStatus::Pending], true) || (bool) $history->office_cancelled;

        return $official ? 'Message from the office: ' : 'Note from the office: ';
    }

    public function hasRecordedChanges(): bool
    {
        return $this->histories->total() > 0;
    }

    public function pageIsEmpty(): bool
    {
        return $this->histories->total() > 0 && $this->histories->isEmpty();
    }

    private function onLastPage(): bool
    {
        return $this->histories->currentPage() >= $this->histories->lastPage();
    }
}
