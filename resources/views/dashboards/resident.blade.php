@extends('layouts.authenticated')
@section('dashboard')
{{-- Resident Home, screen 4 of docs/design/direction-d.html: greeting, the newest request with its progress,
     the next appointment with the QR ticket, "New request". On wider screens the recent requests and the status
     summary sit beside it. Data: ResidentHomePresenter. --}}
@php($latest = $home->latest())
@php($next = $home->nextAppointment())
@php($readyCount = $counts[\App\Enums\ReservationStatus::ReadyForPickup->value])
<section class="dash-banner scene-sky" aria-labelledby="welcome-heading" data-ambient data-reveal>
    <div class="dash-banner-copy">
        <h2 id="welcome-heading">{{ $home->greeting() }}</h2>
        <p>{{ $home->subline() }}</p>
    </div>
    <x-ui.illustration name="greeting" class="dash-banner-illus"/>
</section>
@if($showResidencyBanner)
    @include('partials.residency-status', ['resident' => auth()->user()])
@endif
<x-attention-panel :items="$attention"/>

<div class="rh-grid">
    <div class="u-stack">
        @if($latest)
            <article class="ui-card rh-request u-spot" aria-labelledby="rh-request-title" data-reveal>
                <div class="rh-request-top">
                    <div class="min-w-0"><p class="ui-card-sub">Request #{{ $latest->id }}</p><h3 id="rh-request-title">{{ $latest->service->name }}</h3></div>
                    <x-ui.status-badge :status="$latest->status"/>
                </div>
                @if($steps = $home->progress($latest))
                    <div class="rh-progress" role="img" aria-label="Step {{ $steps }} of {{ $home->flowLength() }}">
                        <div class="rh-steps">@for($i = 1; $i <= $home->flowLength(); $i++)<span @class(['is-on' => $i <= $steps])></span>@endfor</div>
                        <div class="rh-step-labels" aria-hidden="true"><span>Submitted</span><span>Approved</span><span>Completed</span></div>
                    </div>
                @endif
                <p class="rh-request-text">{{ \App\View\Presenters\ResidentRequestCopy::meaning($latest) }}</p>
                <a class="btn btn-ghost rh-request-link" href="{{ route('resident.reservations.show', $latest) }}">Open request<x-app-icon name="arrow"/></a>
            </article>
        @endif
        <x-recent-reservations :reservations="$recentReservations"/>
    </div>
    <div class="u-stack">
        @if($next)
            <article class="ui-card rh-next u-spot" aria-labelledby="rh-next-heading" data-reveal>
                <p class="ui-stat-label" id="rh-next-heading"><x-app-icon name="calendar"/>Next appointment</p>
                <div class="rh-next-body">
                    <span class="rh-date-chip" aria-hidden="true"><small>{{ $next->appointment->date->format('M') }}</small>{{ $next->appointment->date->format('j') }}</span>
                    <div class="min-w-0"><b><time datetime="{{ $next->appointment->date->toDateString() }}">{{ $next->appointment->date->format('l, F j') }}</time></b><p>{{ $next->appointment_time_range }}</p></div>
                </div>
                <a class="btn btn-secondary rh-block" href="{{ route('resident.qr-tickets.index') }}"><x-app-icon name="qr"/>Show QR ticket</a>
            </article>
        @endif
        @if($readyCount > 0)
            <p class="alert alert-info mb-0" data-reveal>You have documents ready for pickup. Bring your QR ticket to the Barangay Calayo office.</p>
        @endif
        @if($home->canSubmit())
            <div class="rh-new" data-reveal>
                <a class="btn btn-primary btn-lg rh-block" href="{{ route('resident.reservations.create') }}"><x-app-icon name="plus"/>New request</a>
                <p class="ui-card-sub">You can have one active request per service.</p>
            </div>
        @else
            <a class="btn btn-secondary rh-block" href="{{ route('resident.profile.edit') }}" data-reveal>Review your profile<x-app-icon name="arrow"/></a>
        @endif
        <x-dashboard-statuses :statuses="$statuses" :counts="$counts" :total="$totalReservations"/>
    </div>
</div>
@endsection
