{{-- Request details page ni admin: status, check-in, bayad, certificate at more actions. --}}
@extends('layouts.authenticated')
@section('breadcrumbs')<li><a href="{{ route('admin.reservations.index') }}">Requests</a></li>@endsection
@section('dashboard')
<a href="{{ route('admin.reservations.index') }}" class="rv-back"><x-app-icon name="chevron-left"/>Back to requests</a>
@if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please check your request.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if($detail->residentDeactivated())<div class="alert alert-warning" role="alert" data-resident-deactivated><strong>This resident's account is deactivated.</strong> Their QR ticket is denied at the scanner. Confirm with the office before you release anything.</div>@endif
@if($detail->residencyRejectedOn())<div class="alert alert-danger" role="alert" data-residency-rejected><strong>Resident's residency was rejected on {{ $detail->residencyRejectedOn() }}.</strong> Review before releasing. You can continue this request, or cancel it with a reason under More actions. <a class="alert-link" href="{{ route('admin.users.show', $reservation->user) }}">Open resident profile</a></div>@endif
@include('messages.new-notice')

<section class="rq-head rq-banner" aria-labelledby="admin-request-heading" data-request-header data-reveal>
    @include('admin.reservations.request-art')
    <div class="rq-head-text">
        <p class="rq-caption"><x-app-icon name="document"/>Document request</p>
        <h2 id="admin-request-heading">{{ $reservation->service->name }}</h2>
        <div class="rq-head-meta">
            <x-ui.status-badge :status="$detail->status()"/>
            @if($reservation->needsCorrection())<x-ui.badge tone="warn" icon="clock">Waiting for the resident's correction</x-ui.badge>@elseif($reservation->wasCorrected())<x-ui.badge tone="ok" icon="check">Corrected by the resident</x-ui.badge>@endif
            @if($detail->closedWithoutRelease())<x-ui.badge tone="danger" icon="ban">Closed without release</x-ui.badge>@endif
            <span class="rq-submission"><x-app-icon name="calendar"/>{{ $detail->headerMeta() }}</span>
            <span class="rq-fee-summary"><x-app-icon name="cash"/>Fee {{ $detail->fee() }} · {{ $detail->paymentLabel() }}</span>
        </div>
    </div>
    @if($detail->mainAction())
        <div class="rq-head-actions">
            <a class="btn btn-primary" href="{{ $detail->mainAction()['href'] }}" data-main-action>{{ $detail->mainAction()['label'] }}</a>
        </div>
    @endif
    <nav class="rq-jumps" aria-label="Jump to request section">
        <a href="#process-heading"><x-app-icon name="edit"/>Process</a>
        <a href="#messages"><x-app-icon name="mail"/>Messages</a>
        <a href="#requirements-heading"><x-app-icon name="upload"/>Files</a>
        <a href="#checkin-heading"><x-app-icon name="calendar"/>Check-in</a>
        <a href="#fee-heading"><x-app-icon name="cash"/>Payment</a>
        <a href="#activity-heading"><x-app-icon name="history"/>Activity</a>
    </nav>
</section>

<div class="rq-grid rq-detail">
    <div class="rq-main">
        @if($reopen)@include('admin.reservations.reopen')@endif
        @if($detail->status() === \App\Enums\ReservationStatus::ReadyForPickup)
            <x-ui.card icon="bag" title="Pickup checklist" heading-id="pickup-heading" :subtitle="$detail->pickupProgress()" class="rq-card" data-reveal>
                @include('admin.reservations.pickup-checklist')
            </x-ui.card>
        @endif

        <x-ui.card icon="edit" title="Process this request" heading-id="process-heading" class="rq-card" data-reveal>
            <div class="rv-callout tone-{{ $detail->status()->value }}">
                <span class="rv-callout-icon" aria-hidden="true"><x-app-icon :name="$detail->status()->icon()"/></span>
                <div>
                    <strong>Current task</strong>
                    <p>{{ $detail->currentTask() }}</p>
                    @if($residentExplanation)<p><strong>Explanation shared with the Resident:</strong> {{ $residentExplanation }}</p>@endif
                </div>
            </div>
            <div class="mt-3">
                @if($completionBlockReason || $progressBlock)
                    <p class="alert alert-warning mb-0" role="alert">{{ $completionBlockReason ?? $progressBlock }}</p>
                    @if($detail->canPrintAtCounter())@include('admin.reservations.print-now', ['class' => 'mt-3'])@endif
                @elseif($detail->transitions() === [])
                    <p class="mb-0 app-note">This request is {{ strtolower($detail->status()->label()) }}. No further status changes are available.</p>
                @else
                    @if($detail->status() === \App\Enums\ReservationStatus::ReadyForPickup && $paymentStatus === \App\Enums\PaymentStatus::FeeNotRecorded)
                        <p class="app-note">This historical reservation has no recorded fee and retains the legacy completion workflow.</p>
                    @endif
                    <form method="POST" action="{{ route('admin.reservations.status', $reservation) }}" @if($detail->status() === \App\Enums\ReservationStatus::Approved) data-ready-modal @endif>
                        @csrf @method('PATCH')
                        <input type="hidden" name="expected_status" value="{{ $detail->status()->value }}">
                        @if($detail->status() === \App\Enums\ReservationStatus::ReadyForPickup)<p class="alert alert-warning" data-id-check><strong>Check a valid ID before releasing.</strong></p>@endif
                        <label class="form-label" for="next-status">Next status</label>
                        <select id="next-status" name="status" class="form-select" required data-reservation-status><option value="">Choose a status</option>@foreach($detail->transitions() as $next)<option value="{{ $next->value }}" @selected(old('status') === $next->value)>{{ $next->label() }}</option>@endforeach</select>
                        @if($detail->status() === \App\Enums\ReservationStatus::Approved)
                            <div class="mt-3" data-ready-confirmation data-certificate-prepared="{{ $hasPreparedCertificate ? '1' : '0' }}" @if(old('status') !== 'ready_for_pickup') hidden @endif>
                                @if(! $hasPreparedCertificate)<p class="app-note">Confirm the resident can visit the office. For pay-first requests, print after payment.</p>@endif
                                <div class="form-check"><input class="form-check-input" type="checkbox" id="confirm-ready" name="confirm_ready" value="1" data-ready-accepted><label class="form-check-label" for="confirm-ready">Mark this request as Ready for Pickup?</label></div>
                                @error('confirm_ready')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <noscript><p class="app-note mt-3">Before marking Ready for Pickup, confirm the action below.</p><div class="form-check"><input class="form-check-input" type="checkbox" id="confirm-ready-noscript" name="confirm_ready" value="1"><label class="form-check-label" for="confirm-ready-noscript">Mark this request as Ready for Pickup?</label></div></noscript>
                        @endif
                        <label class="form-label mt-3" for="processing-notes">Processing note</label>
                        <textarea class="form-control" id="processing-notes" name="notes" rows="3" maxlength="2000" aria-describedby="notes-help" data-reservation-notes>{{ old('status') !== 'rejected' ? old('notes') : '' }}</textarea>
                        <p id="notes-help" class="form-text">@if($reservation->needsCorrection())Explain why review can continue before the resident responds.@else Optional.@endif Visible to Admin users only. Each change is recorded with your name and time.</p>
                        <button type="submit" class="btn btn-primary w-100 mt-2" data-saving-label="Saving…">{{ $detail->status() === \App\Enums\ReservationStatus::ReadyForPickup ? 'Mark as Completed' : 'Update status' }}</button>
                    </form>
                    @if($canReturn)@include('admin.reservations.return-for-correction')@endif
                    @if($detail->status() === \App\Enums\ReservationStatus::Approved)
                        @push('modals')
                        <div class="modal fade reservation-confirmation" id="ready-confirmation-modal" tabindex="-1" aria-labelledby="ready-modal-heading" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><span class="ui-confirm-icon" aria-hidden="true"><x-app-icon name="bag"/></span><h3 class="modal-title h5" id="ready-modal-heading">Mark this request as Ready for Pickup?</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                                <div class="modal-body">
                                    @if(! $hasPreparedCertificate)<p>Confirm the resident can visit the office. For pay-first requests, print after payment. The resident is told the request is ready.</p>
                                    @else<p>The resident is told the request is ready.</p>@endif
                                </div>
                                <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="button" data-ready-continue>Confirm Ready for Pickup</button></div>
                            </div></div>
                        </div>
                        @endpush
                    @endif
                @endif
            </div>
        </x-ui.card>

        @include('messages.thread')

        @include('admin.reservations.document-preparation')

        <x-ui.card icon="upload" title="Requirements and attachments" heading-id="requirements-heading" class="rq-card" data-reveal>
            @include('resident.reservations.historical-requirements')
            @include('resident.reservations.attachments', ['attachmentRoute' => 'admin.reservations.attachments.download'])
        </x-ui.card>

        <x-ui.card icon="status" title="Status timeline" heading-id="status-timeline-heading" class="rq-card" data-reveal>
            <x-status-stepper :status="$detail->status()"/>
        </x-ui.card>

        @include('admin.reservations.activity-timeline')
    </div>

    <aside class="rq-side" aria-label="Resident, appointment and payment">
        <x-ui.card icon="account" title="Resident" heading-id="resident-card-heading" class="rq-card" data-reveal>
            <div class="rv-person"><x-resident-avatar :user="$reservation->user" :initials="true"/><div><span class="rv-person-name">{{ $detail->residentName() }}</span>@if($detail->renamedTo())<small class="d-block app-note">Now: {{ $detail->renamedTo() }}</small>@endif</div></div>
            <dl class="rv-facts mt-3">
                <div><dt><x-app-icon name="mail"/>Email</dt><dd>{{ $reservation->user->email }}</dd></div>
                @if($detail->contact())<div><dt><x-app-icon name="phone"/>Contact</dt><dd>{{ $detail->contact() }}</dd></div>@endif
            </dl>
            <a class="panel-link mt-3" href="{{ route('admin.users.show', $reservation->user) }}">Open resident profile <x-app-icon name="arrow"/></a>
        </x-ui.card>

        @include('admin.reservations.check-in')

        <x-ui.card icon="cash" title="Fee and payment" heading-id="fee-heading" class="rq-card" data-reveal>
            <dl class="rv-facts">
                <div><dt>Service Fee</dt><dd>{{ $detail->fee() }}</dd></div>
            </dl>
            @include('reservations.payment-status', ['admin' => true])
        </x-ui.card>

        @if($reservation->qrTicket)
            <x-ui.card icon="qr" title="QR Ticket" heading-id="qr-lifecycle-heading" class="rq-card" data-reveal>
                <dl class="rv-facts">
                    <div><dt>Status</dt><dd>{{ $reservation->qrTicket->isUsed() || $detail->status() === \App\Enums\ReservationStatus::Completed ? 'Used / Historical' : ($detail->status()->canReceiveQrTicket() ? 'Active' : 'Unavailable') }}</dd></div>
                    <div><dt>QR ticket issued</dt><dd>{{ $reservation->qrTicket->generated_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</dd></div>
                    @if($reservation->qrTicket->isUsed())
                        <div><dt>Completed</dt><dd><time datetime="{{ $reservation->qrTicket->used_at->toIso8601String() }}">{{ $reservation->qrTicket->used_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</time></dd></div>
                        <div><dt>Processed by</dt><dd>{{ $reservation->qrTicket->usedBy?->name ?? 'Former account' }}</dd></div>
                    @endif
                </dl>
                <p class="app-note mt-2 mb-0">{{ $reservation->qrTicket->isUsed() || $detail->status() === \App\Enums\ReservationStatus::Completed ? 'This ticket cannot be reused. Its original credential is kept as a historical record.' : 'Scanning verifies this ticket only. It becomes used when an Admin completes the reservation.' }}</p>
                @if($detail->status() === \App\Enums\ReservationStatus::Completed && ! $reservation->qrTicket->isUsed())<p class="app-note mt-2 mb-0">QR usage metadata was not recorded for this earlier completion. Refer to the activity below.</p>@endif
            </x-ui.card>
        @endif

        <x-ui.card icon="info" title="Request information" heading-id="request-info-heading" class="rq-card" data-reveal>
            <dl class="rv-facts">
                <div><dt>Submitted</dt><dd>{{ $reservation->created_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ $reservation->updated_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</dd></div>
            </dl>
            @include('resident.reservations.document-information')
            @if($canCorrect && ! $reservation->document)<a class="btn btn-secondary mt-3" href="{{ route('admin.reservations.details.edit', $reservation) }}" data-correct-details><x-app-icon name="edit"/>Correct details</a>@endif
            @if($documentPreviewAvailable && ! $detail->status()->canPrepareDocument())<a class="btn btn-outline-primary mt-3" href="{{ route('admin.reservations.document-preview.show', $reservation) }}">Preview Document</a>@endif
        </x-ui.card>

        @include('reservations.followups')
    </aside>
</div>

@if($detail->hasMoreActions())
    <section class="rq-more" aria-labelledby="more-actions-heading" data-more-actions>
        <header class="rq-more-head">
            <h2 id="more-actions-heading"><x-app-icon name="alert"/> More actions</h2>
            <p>These actions stop or close the request. Each one asks you to confirm and is recorded with your name and time.</p>
        </header>
        <div class="rq-more-grid">
            @if($detail->canReject())
                <div class="rq-more-item" data-more-action="reject">
                    <h3>Reject request</h3>
                    <form method="POST" action="{{ route('admin.reservations.status', $reservation) }}"
                          data-confirm="Reject request #{{ $reservation->id }}?" data-confirm-detail="The resident is told the request was rejected and reads your explanation." data-confirm-action="Reject request">
                        @csrf @method('PATCH')
                        <input type="hidden" name="expected_status" value="{{ $detail->status()->value }}">
                        <input type="hidden" name="status" value="{{ \App\Enums\ReservationStatus::Rejected->value }}">
                        <label class="form-label" for="resident-message">Resident explanation for rejection</label>
                        <textarea id="resident-message" name="resident_message" class="form-control" rows="3" maxlength="1000" required aria-describedby="resident-message-help">{{ old('resident_message') }}</textarea>
                        <p id="resident-message-help" class="form-text">Required when rejecting. The Resident reads this explanation, so leave out internal notes and other people's private information.</p>
                        <label class="form-label" for="reject-notes">Processing note</label>
                        <textarea id="reject-notes" name="notes" class="form-control" rows="2" maxlength="2000" required aria-describedby="reject-notes-help">{{ old('status') === 'rejected' ? old('notes') : '' }}</textarea>
                        <p id="reject-notes-help" class="form-text">Required for rejection. Visible to Admin users only.</p>
                        <button class="btn btn-sm btn-outline-danger" type="submit">Reject request</button>
                    </form>
                </div>
            @endif
            @if($detail->canMarkMissed())
                <div class="rq-more-item" data-more-action="mark-missed">
                    <h3>Mark as missed</h3>
                    @include('admin.reservations.mark-missed')
                </div>
            @elseif($detail->markMissedNote())
                <div class="rq-more-item" data-more-action="mark-missed"><h3>Mark as missed</h3><p class="app-note mb-0">Mark as missed: {{ $detail->markMissedNote() }}</p></div>
            @endif
            @if($detail->canOfficeCancel())
                <div class="rq-more-item" data-more-action="office-cancel">
                    <h3>Cancel by office</h3>
                    @include('admin.reservations.office-cancel')
                </div>
            @elseif($detail->officeCancelNote())
                <div class="rq-more-item" data-more-action="office-cancel"><h3>Cancel by office</h3><p class="app-note mb-0">Cancel by office: {{ $detail->officeCancelNote() }}</p></div>
            @endif
            @if($detail->canCloseWithoutRelease())
                <div class="rq-more-item" data-more-action="close-without-release">
                    <h3>Close without release</h3>
                    @include('admin.reservations.close-without-release')
                </div>
            @endif
        </div>
    </section>
@endif
@endsection
