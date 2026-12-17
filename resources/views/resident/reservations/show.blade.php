@extends('layouts.authenticated')
@section('breadcrumbs')<li><a href="{{ route('resident.reservations.index') }}">My Requests</a></li>@endsection
@section('dashboard')
{{-- Request details (06D): one page for the former reservation details and request status pages. Header with
     the one next action, the status timeline, then appointment, files, answers, fee and payment.
     Data: ResidentRequestPresenter; shared partials keep the same wording as the Admin page. --}}
@php
    $status = $details->status();
    $date = $reservation->appointment->date;
    $action = $details->nextAction();
@endphp
<a href="{{ route('resident.reservations.index') }}" class="rv-back" aria-label="Back to My Requests"><x-app-icon name="chevron-left"/>My Requests</a>

@if($scheduleNotice)<div class="alert alert-warning" role="alert" data-schedule-notice><strong>Your appointment needs attention.</strong> {{ $scheduleNotice }}</div>@endif
@if($residencyRejectedOn)<div class="alert alert-danger" role="alert" data-residency-rejected><strong>Your residency was not approved on {{ $residencyRejectedOn->timezone('Asia/Manila')->format('F j, Y') }}.</strong> This request stays open while the office decides. It can still continue, or the office can cancel it and tell you why. <a class="alert-link" href="{{ route('resident.profile.edit') }}#resubmit">Request review again</a></div>@endif
@error('correction')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
@include('messages.new-notice')

<section class="rr-hero tone-{{ $status->value }}" aria-labelledby="request-heading" data-reveal>
    <div class="rr-hero-top">
        <div class="min-w-0">
            <p class="rr-card-ref">Request #{{ $reservation->id }}</p>
            <h2 id="request-heading" class="rr-hero-title">{{ $reservation->service->name }}</h2>
            @if($reservation->service->description)<p class="rr-hero-desc">{{ $reservation->service->description }}</p>@endif
        </div>
        <x-ui.status-badge :status="$status"/>
    </div>
    @if($steps = $details->progress())
        <div class="rr-hero-progress" role="img" aria-label="Step {{ $steps }} of {{ $details->flowLength() }}">
            <span class="rr-bar is-lg">@for($i = 1; $i <= $details->flowLength(); $i++)<i @class(['is-on' => $i <= $steps])></i>@endfor</span>
            <span class="rr-bar-labels" aria-hidden="true"><span>Submitted</span><span>Approved</span><span>Completed</span></span>
        </div>
    @endif
    <div class="rr-hero-message">
        <span class="rr-hero-icon" aria-hidden="true"><x-app-icon name="bell"/></span>
        <div class="min-w-0">
            <strong>What this means</strong>
            <p>{{ $details->meaning() }}</p>
            @if($residentMessage)<p class="rr-office-message"><strong>Message from the office:</strong> {{ $residentMessage }}</p>@endif
        </div>
    </div>
    @if($action)
        <div class="rr-hero-actions" role="group" aria-labelledby="next-step-heading">
            <h2 id="next-step-heading" class="visually-hidden">Your next step</h2>
            <a href="{{ $action['href'] }}" @class(['btn btn-lg', 'btn-primary' => $action['tone'] === 'primary', 'btn-secondary' => $action['tone'] === 'secondary', 'btn-outline-danger' => $action['tone'] === 'danger']) data-next-action><x-app-icon :name="$action['icon']"/>{{ $action['label'] }}</a>
        </div>
    @endif
</section>

@if($details->payFirstNote())<p class="rr-pay-first" role="status" data-pay-first><span class="rr-pay-first-icon" aria-hidden="true"><x-app-icon name="cash"/></span><span>{{ $details->payFirstNote() }}</span></p>@endif
@include('resident.reservations.pickup-plan')

<div class="rr-detail-grid">
    <div class="rr-detail-main">
        <x-ui.card icon="status" title="Status timeline" heading-id="timeline-heading" subtitle="Oldest first, in Philippine time." data-reveal>
            <ol class="sb-tl">
                @foreach($details->timeline() as $row)
                    <li class="is-{{ $row['state'] }}" style="--tl-i: {{ $loop->index }}" @if($row['step'] ?? false) aria-current="step" @endif>
                        <span class="sb-tl-dot" aria-hidden="true">@if($row['state'] !== 'todo')<x-app-icon :name="$row['state'] === 'current' ? 'status' : 'check'"/>@endif</span>
                        <div class="min-w-0">
                            <div class="rr-tl-head">
                                <b>{{ $row['title'] }}</b>
                                <span class="visually-hidden">({{ ['done' => 'done', 'current' => 'Current status', 'todo' => 'not yet'][$row['state']] }})</span>
                                @if($row['from'])<span class="visually-hidden">{{ $row['from']->label() }} changed to {{ $row['status']->label() }}</span>@endif
                            </div>
                            @if($row['time'])<small><time datetime="{{ $row['time']->toIso8601String() }}">{{ $row['time']->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</time></small>@endif
                            @if($row['hint'])<small>{{ $row['hint'] }}</small>@endif
                            @foreach($row['messages'] as $message)<p class="rr-tl-note">{{ $message }}</p>@endforeach
                        </div>
                    </li>
                @endforeach
            </ol>
            @if(! $details->hasRecordedChanges())
                <p class="app-note mb-0">No status changes recorded yet. Your current status is {{ $status->label() }}.</p>
            @elseif($details->pageIsEmpty())
                <p>No timeline entries on this page.</p><a href="{{ route('resident.reservations.show', $reservation) }}">Back to first page</a>
            @endif
            {{ $histories->links('pagination.civic', ['showSummary' => true]) }}
        </x-ui.card>

        @include('messages.thread')

        <x-ui.card icon="upload" title="Files and requirements" heading-id="requirements-heading" class="rr-files-card" data-reveal>
            @include('resident.reservations.historical-requirements')
            @include('resident.reservations.attachments', ['attachmentRoute' => 'resident.reservations.attachments.download'])
            @if($canEdit && ! $reservation->needsCorrection())<a class="btn btn-secondary mt-3" href="{{ route('resident.reservations.edit', $reservation) }}" data-edit-request><x-app-icon name="edit"/>Change my answers or files</a>@endif
            @if($details->canPreviewDocument())<a class="btn btn-secondary mt-3" href="{{ route('resident.reservations.document-preview.show', $reservation) }}"><x-app-icon name="eye"/>Preview Document</a>@endif
        </x-ui.card>

        @if($reservation->resident_snapshot || $reservation->documentAnswers->isNotEmpty())
            <x-ui.card icon="list" title="Your answers" heading-id="answers-heading" class="rr-answers-card" data-reveal>
                @include('resident.reservations.document-information')
            </x-ui.card>
        @endif
    </div>

    <aside class="rr-detail-aside" aria-label="Appointment, payment and actions">
        <x-ui.card icon="calendar" title="Appointment" heading-id="appointment-heading" data-reveal>
            <div class="rr-appt">
                <span class="rr-date-chip is-lg" aria-hidden="true"><small>{{ $date->format('M') }}</small>{{ $date->format('j') }}</span>
                <div class="min-w-0"><b><time datetime="{{ $date->toDateString() }}">{{ $date->format('l, F j, Y') }}</time></b><span>{{ $details->session() }}</span></div>
            </div>
            @include('reservations.appointment-note')
            <dl class="rr-kv">
                <dt>Submitted</dt><dd><time datetime="{{ $reservation->created_at->toIso8601String() }}">{{ $reservation->created_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</time></dd>
                <dt>Last updated</dt><dd><time datetime="{{ $reservation->updated_at->toIso8601String() }}">{{ $reservation->updated_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</time></dd>
            </dl>
            <p class="app-note mt-2 mb-0">Times are shown in Philippine time.</p>
        </x-ui.card>

        <x-ui.card icon="cash" title="Fee and payment" heading-id="fee-heading" class="rr-fee-card" data-reveal>
            <x-slot:actions><span class="rr-pay-badge {{ $details->paymentTone() }}">{{ $paymentStatus->label() }}</span></x-slot:actions>
            <dl class="rr-kv">
                <dt>Service Fee</dt><dd>{{ \App\Support\ServiceFee::format($reservation->fee_snapshot) }}</dd>
                <dt>How to pay</dt><dd>On-site, at the barangay hall</dd>
            </dl>
            @include('reservations.payment-status', ['admin' => false])
        </x-ui.card>

        @if($reservation->qrTicket && $status->canDisplayQrTicket())
            <a class="rr-ticket-shortcut" href="{{ route('resident.qr-tickets.show', $reservation->qrTicket) }}" data-reveal>
                <span class="rr-ticket-shortcut-icon" aria-hidden="true"><x-app-icon name="qr"/></span>
                <span class="min-w-0"><b>{{ $status === \App\Enums\ReservationStatus::Completed ? 'Historical QR ticket' : 'Your QR ticket' }}</b><small>{{ $status === \App\Enums\ReservationStatus::Completed ? 'Kept for your records.' : 'Show it at the barangay hall.' }}</small></span>
                <x-app-icon name="arrow"/>
            </a>
        @endif

        @include('resident.reservations.cancellation-form')
        @include('reservations.followups')
    </aside>
</div>
@endsection
