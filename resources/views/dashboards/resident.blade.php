{{-- Home ng resident. --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    Resident Home, phone muna: greeting sa tabing-dagat na may "New request", shortcuts, pinakabagong request
    na may limang hinto at susunod na appointment na may QR ticket. Sa malapad na screen, nasa tabi ang recent
    requests at status summary. Data: ResidentHomePresenter.
--}}
@php($latest = $home->latest())
@php($next = $home->nextAppointment())
@php($readyCount = $counts[\App\Enums\ReservationStatus::ReadyForPickup->value])
<section class="dash-banner rh-hero scene-sky" aria-labelledby="welcome-heading" data-ambient data-reveal>
    <div class="dash-banner-copy">
        <p class="rp-eyebrow"><x-app-icon name="calendar"/>{{ $home->date()->format('l, F j') }}</p>
        <h2 id="welcome-heading">{{ $home->greeting() }}</h2>
        <p>{{ $home->subline() }}</p>
        <div class="dash-banner-actions">
            @if($home->canSubmit())
                <a class="btn btn-primary btn-lg" href="{{ route('resident.reservations.create') }}"><x-app-icon name="plus"/>New request</a>
                <small class="rh-hero-note">You can have one active request per service.</small>
            @else
                <a class="btn btn-secondary btn-lg" href="{{ route('resident.profile.edit') }}">Review your profile<x-app-icon name="arrow"/></a>
            @endif
        </div>
    </div>
    <x-ui.illustration name="greeting" class="dash-banner-illus"/>
</section>
<nav class="rh-quick" aria-label="Shortcuts" data-reveal>
    <a href="{{ route('resident.reservations.index') }}"><span class="rh-quick-icon" aria-hidden="true"><x-app-icon name="document"/></span>My Requests</a>
    <a href="{{ route('resident.qr-tickets.index') }}"><span class="rh-quick-icon" aria-hidden="true"><x-app-icon name="qr"/></span>QR tickets</a>
    <a href="{{ route('resident.messages.index') }}"><span class="rh-quick-icon" aria-hidden="true"><x-app-icon name="chat"/></span>Messages</a>
    <a href="{{ route('resident.notifications.index') }}"><span class="rh-quick-icon" aria-hidden="true"><x-app-icon name="bell"/></span>Updates</a>
</nav>
@if($showResidencyBanner)
    @include('partials.residency-status', ['resident' => auth()->user()])
@endif
<x-attention-panel :items="$attention"/>

<div class="rh-grid">
    <div class="u-stack">
        @if($latest)
            <article class="ui-card rh-request tone-{{ $latest->status->value }} u-spot" aria-labelledby="rh-request-title" data-reveal>
                <div class="rh-request-top">
                    <x-certificate-art/>
                    <div class="min-w-0"><p class="ui-card-sub">Request #{{ $latest->id }}</p><h3 id="rh-request-title">{{ $latest->service->name }}</h3><x-ui.status-badge :status="$latest->status"/></div>
                </div>
                @if($steps = $home->progress($latest))<x-request-progress :steps="$steps" :total="$home->flowLength()"/>@endif
                <p class="rh-request-text">{{ \App\View\Presenters\ResidentRequestCopy::meaning($latest) }}</p>
                <a class="btn btn-secondary rh-request-link" href="{{ route('resident.reservations.show', $latest) }}">Open request<x-app-icon name="arrow"/></a>
            </article>
        @endif
        <x-recent-reservations :reservations="$recentReservations"/>
    </div>
    <div class="u-stack">
        @if($next)
            <article class="ui-card rh-next u-spot" aria-labelledby="rh-next-heading" data-reveal>
                <p class="ui-stat-label" id="rh-next-heading"><x-app-icon name="calendar"/>Next appointment</p>
                <div class="rh-next-body">
                    <span class="rr-date-chip is-lg" aria-hidden="true"><small>{{ $next->appointment->date->format('M') }}</small>{{ $next->appointment->date->format('j') }}</span>
                    <div class="min-w-0"><b><time datetime="{{ $next->appointment->date->toDateString() }}">{{ $next->appointment->date->format('l, F j') }}</time></b><p>{{ $next->appointment_time_range }}</p></div>
                </div>
                <a class="btn btn-primary rh-block" href="{{ route('resident.qr-tickets.index') }}"><x-app-icon name="qr"/>Show QR ticket</a>
            </article>
        @endif
        @if($readyCount > 0)
            <p class="rh-ready" data-reveal><span class="rh-ready-icon" aria-hidden="true"><x-app-icon name="bag"/></span><span>You have documents ready for pickup. Bring your QR ticket to the Barangay Calayo office.</span></p>
        @endif
        <x-dashboard-statuses :statuses="$statuses" :counts="$counts" :total="$totalReservations"/>
    </div>
</div>
@endsection
