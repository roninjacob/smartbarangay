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
use App\Services\CertificatePreparationState;
use App\Services\CheckInReservations;
use App\Services\GeneratedReservationDocuments;
use App\Services\ReservationActivityTimeline;
use App\Services\ReservationDocumentPreview;
use App\Services\ReservationFollowups;
use App\Services\ReservationPayments;
use App\Services\ReservationTransitions;
use App\View\Presenters\AdminRequestListPresenter;
use App\View\Presenters\ReservationDetailPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReservationController extends Controller
{
    use ShowsMessages;

    public const COMPLETION_CHECKIN_REQUIRED = ReservationTransitions::CHECKIN_REQUIRED;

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

    public function show(Reservation $reservation, CertificatePreparationState $documents, GeneratedReservationDocuments $generated, ReservationFollowups $followups, ReservationPayments $payments, ReservationTransitions $transitions): View
    {
        $reservation->load(['user', 'service.serviceRequirements', 'service.documentTemplate', 'document.generator', 'document.printer', 'schedule', 'qrTicket.usedBy', 'attachments.requirementSnapshot', 'requirementSnapshots', 'documentAnswers', 'payment.recorder', 'arrival.verifier']);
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
        $completionBlockReason = $reservation->status === ReservationStatus::ReadyForPickup ? $transitions->releaseBlock($reservation) : null;
        $finalizeBlock = $generated->finalizeBlock($reservation);
        $canGenerateCertificate = $finalizeBlock === null && $previewAvailable && is_int($snapshot['version'] ?? null) && $snapshot['version'] > 0;
        $markMissedBlock = $followups->markMissedBlock($reservation);
        $officeCancelBlock = $followups->officeCancelBlock($reservation);
        $closeBlock = $followups->closeWithoutReleaseBlock($reservation);
        $closure = $reservation->releaseClosure();
        $canReopen = $followups->reopenBlock($reservation) === null;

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
            'canReopen' => $canReopen,
            'newerRequest' => $canReopen ? $reservation->newerRequestForSameService() : null,
            'voidedDocument' => $reservation->voidedDocuments()->first(),
            'activities' => app(ReservationActivityTimeline::class)->forReservation($reservation->id),
            'detail' => new ReservationDetailPresenter($reservation, $checkin, $checkinVerified, $paymentStatus, $paymentBlockReason,
                $completionBlockReason, $certificateState, $finalizeBlock, $canGenerateCertificate, $markMissedBlock, $officeCancelBlock, $closeBlock, $closure !== null),
        ]);
    }

    public function updateStatus(UpdateReservationStatusRequest $request, Reservation $reservation, ReservationTransitions $transitions): RedirectResponse
    {
        $data = $request->validated();
        $transitions->apply($request->user(), $reservation->id, ReservationStatus::from($data['status']), $data['expected_status'],
            $data['notes'] ?? null, $data['resident_message'] ?? null);

        return to_route('admin.reservations.show', $reservation)->with('status', 'Reservation status updated. The change has been recorded in history.');
    }

    private function shellData(string $heading): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'Requests'];
    }
}
