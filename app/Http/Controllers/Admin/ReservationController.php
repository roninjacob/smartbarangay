<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ShowsMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterReservationsRequest;
use App\Http\Requests\Admin\UpdateReservationStatusRequest;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\AccountEligibility;
use App\Services\CertificatePreparationState;
use App\Services\CheckInReservations;
use App\Services\GeneratedReservationDocuments;
use App\Services\QrTicketIssuer;
use App\Services\ReservationActivityTimeline;
use App\Services\ReservationDocumentPreview;
use App\Services\ReservationFollowups;
use App\Services\ReservationNotifications;
use App\Services\ReservationPayments;
use App\View\Presenters\AdminRequestListPresenter;
use App\View\Presenters\ReservationDetailPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReservationController extends Controller
{
    use ShowsMessages;

    public const COMPLETION_CHECKIN_REQUIRED = 'Record check-in before marking this request Completed.';

    public function index(FilterReservationsRequest $request): View
    {
        $filters = $request->validated();
        $today = now('Asia/Manila')->startOfDay();
        $overview = Reservation::adminOverview($today->copy()->utc(), $today->copy()->addDay()->utc());
        $reservations = Reservation::with(['user', 'service', 'schedule', 'messageThread' => fn ($thread) => $thread->withUnreadCount(UserRole::Admin)])->withReleaseClosure()
            ->adminFilters($filters)
            ->withStatus($filters['status'] ?? null)
            ->newestFirst()->paginate(10)->appends($filters);
        // Only the Past appointment list offers "Mark as missed"; null means the action is available for that row.
        $markMissed = ($filters['followup'] ?? null) === 'past_appointment'
            ? $reservations->getCollection()->mapWithKeys(fn (Reservation $row) => [$row->id => app(ReservationFollowups::class)->markMissedBlock($row)])->all()
            : [];

        return view('admin.reservations.index', [...$this->shellData('Requests'),
            'overview' => $overview, 'reservations' => $reservations, 'filters' => $filters,
            'list' => new AdminRequestListPresenter($filters, Reservation::countsByStatus(Reservation::adminFilters($filters))),
            'services' => Service::alphabetical()->get(['id', 'name']),
            'followups' => Reservation::FOLLOWUPS, 'markMissed' => $markMissed]);
    }

    public function show(Reservation $reservation, CertificatePreparationState $documents, GeneratedReservationDocuments $generated, ReservationFollowups $followups, ReservationPayments $payments): View
    {
        $reservation->load(['user', 'service.serviceRequirements', 'service.documentTemplate', 'document.generator', 'schedule', 'qrTicket.usedBy', 'attachments.requirementSnapshot', 'requirementSnapshots', 'documentAnswers', 'payment.recorder', 'arrival.verifier']);
        $previewAvailable = ! $reservation->document && app(ReservationDocumentPreview::class)->data($reservation) !== null;
        $snapshot = $reservation->document_template_snapshot;
        $prepared = $documents->isPrepared($reservation);
        $certificateState = $generated->availability($reservation);
        if ($certificateState['available'] && ! $prepared) {
            $certificateState = ['available' => false, 'can_print' => false, 'message' => GeneratedReservationDocuments::INVALID];
        }
        $checkin = $reservation->arrival;
        $checkinVerified = app(CheckInReservations::class)->hasEvidence(request()->session()->get(CheckInReservations::SESSION_KEY), request()->user(), $reservation);
        $paymentStatus = $payments->status($reservation);
        $paymentBlockReason = $payments->completionBlockReason($reservation);
        $completionBlockReason = $reservation->status === ReservationStatus::ReadyForPickup
            ? ($paymentBlockReason ?? ($generated->checkedIn($reservation) ? null : self::COMPLETION_CHECKIN_REQUIRED)
                ?? $generated->completionBlock($reservation)) : null;
        $finalizeBlock = $generated->finalizeBlock($reservation);
        $canGenerateCertificate = $finalizeBlock === null && $previewAvailable && is_int($snapshot['version'] ?? null) && $snapshot['version'] > 0;
        $markMissedBlock = $followups->markMissedBlock($reservation);
        $officeCancelBlock = $followups->officeCancelBlock($reservation);
        $closeBlock = $followups->closeWithoutReleaseBlock($reservation);
        $closure = $reservation->releaseClosure();

        return view('admin.reservations.show', [
            ...$this->shellData('Request #'.$reservation->id), 'reservation' => $reservation,
            'conversation' => $this->conversation(request()->user(), $reservation->user, $reservation),
            'residentExplanation' => $reservation->status === ReservationStatus::Rejected
                ? $reservation->latestHistoryTo(ReservationStatus::Rejected, ['resident_message'])?->resident_message : $closure?->resident_message,
            'checkin' => $checkin,
            'checkinVerified' => $checkinVerified,
            'paymentStatus' => $paymentStatus,
            'completionBlockReason' => $completionBlockReason,
            'hasPreparedCertificate' => $prepared,
            'certificateState' => $certificateState,
            'documentPreviewAvailable' => $previewAvailable,
            'finalizeBlock' => $finalizeBlock,
            'officialsUrl' => GeneratedReservationDocuments::needsOfficials($finalizeBlock) ? route('admin.settings.edit').'#barangay-officials' : null,
            'canGenerateCertificate' => $canGenerateCertificate,
            'markMissedBlock' => $markMissedBlock,
            'activities' => app(ReservationActivityTimeline::class)->forReservation($reservation->id),
            'detail' => new ReservationDetailPresenter($reservation, $checkin, $checkinVerified, $paymentStatus, $paymentBlockReason,
                $completionBlockReason, $certificateState, $finalizeBlock, $canGenerateCertificate, $markMissedBlock, $officeCancelBlock, $closeBlock, $closure !== null),
        ]);
    }

    public function updateStatus(UpdateReservationStatusRequest $request, Reservation $reservation, QrTicketIssuer $tickets): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $reservation, $data, $tickets) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Reservation::lockForUpdate()->findOrFail($reservation->id);
            $next = ReservationStatus::from($data['status']);
            if ($locked->status->value !== $data['expected_status']) {
                throw ValidationException::withMessages(['status' => 'This reservation has changed. Review the latest status before updating.']);
            }
            if (! in_array($next, $locked->status->allowedTransitions(), true)) {
                throw ValidationException::withMessages(['status' => 'This status transition is not allowed.']);
            }
            if ($next === ReservationStatus::Completed && ($reason = app(ReservationPayments::class)->completionBlockReason($locked))) {
                throw ValidationException::withMessages(['status' => $reason]);
            }
            if ($next === ReservationStatus::Completed && ! app(GeneratedReservationDocuments::class)->checkedIn($locked)) {
                throw ValidationException::withMessages(['status' => self::COMPLETION_CHECKIN_REQUIRED]);
            }
            if ($next === ReservationStatus::Completed && ($reason = app(GeneratedReservationDocuments::class)->completionBlock($locked))) {
                throw ValidationException::withMessages(['status' => $reason]);
            }
            $previous = $locked->status;
            $changedAt = now();
            $locked->update(['status' => $next]);
            if ($next === ReservationStatus::Approved) {
                $tickets->issue($locked);
            }
            if ($next === ReservationStatus::Completed) {
                $ticket = $locked->qrTicket()->lockForUpdate()->first();
                if ($ticket && ! $ticket->isUsed()) {
                    // Server-controlled audit fields. The reservation lock also serializes completion replays.
                    $ticket->forceFill(['used_at' => $changedAt, 'used_by' => $request->user()->id])->save();
                }
            }
            $history = $locked->statusHistories()->create([
                'from_status' => $previous, 'to_status' => $next, 'changed_by' => $request->user()->id,
                'notes' => $data['notes'] ?? null, 'resident_message' => $next === ReservationStatus::Rejected ? $data['resident_message'] : null, 'changed_at' => $changedAt,
            ]);
            if (in_array($next, [ReservationStatus::Completed, ReservationStatus::Rejected], true)) {
                app(ReservationFollowups::class)->closePendingCancellation($locked, $request->user(),
                    $next === ReservationStatus::Completed ? 'the request was completed' : 'the request was rejected');
            }
            app(ReservationNotifications::class)->record($next->value, $locked, $history);
        });

        return to_route('admin.reservations.show', $reservation)->with('status', 'Reservation status updated. The change has been recorded in history.');
    }

    private function shellData(string $heading): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'Requests'];
    }
}
