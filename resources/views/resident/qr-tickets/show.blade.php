{{-- Isang QR ticket ng resident. --}}
@extends('layouts.authenticated')
@section('breadcrumbs')<li><a href="{{ route('resident.qr-tickets.index') }}">QR tickets</a></li>@endsection
@section('dashboard')
{{--
    Isang QR ticket, parang boarding pass para sa barangay hall: nasa stub ang malaking code sa puti na may
    quiet zone para sa scanner, nasa body ang request, appointment at dadalhin. Sa phone, stub muna. Data:
    ResidentTicketPresenter.
--}}
@php($state = $presenter->state($ticket))
@php($date = $reservation->appointment->date)
<div class="rr-ticket-page">
    <a href="{{ route('resident.qr-tickets.index') }}" class="rv-back"><x-app-icon name="chevron-left"/>QR tickets</a>

    <div class="rr-ticket-state {{ $state['tone'] }}" role="status">
        <span class="rr-ticket-state-icon" aria-hidden="true"><x-app-icon :name="$state['icon']"/></span>
        <div class="min-w-0"><strong>{{ $state['title'] }}</strong><p>{{ $state['text'] }}</p></div>
    </div>

    <article @class(['rr-ticket', 'is-historical' => ! $state['active']]) aria-labelledby="qr-ticket-heading" data-reveal>
        <div class="rr-ticket-stub">
            <header class="rr-ticket-head">
                <x-brand-mark/>
                <div><strong>Smart<span class="sb-wordmark-gold">Barangay</span></strong><small>Barangay Calayo · Nasugbu, Batangas</small></div>
            </header>
            @if($state['showCode'])
                <figure class="rr-ticket-qr">
                    <div class="rr-ticket-qr-frame"><img src="{{ route('resident.qr-tickets.image', $ticket) }}" width="320" height="320" alt="{{ $state['active'] ? 'QR ticket' : 'Historical QR ticket' }} for request #{{ $reservation->id }}"></div>
                    <figcaption>
                        @if($state['active'])
                            <x-app-icon name="info"/><span>Turn your screen brightness up and hold the phone steady with the whole code visible.</span>
                        @else
                            <x-app-icon name="history"/><span>Historical record</span>
                        @endif
                    </figcaption>
                </figure>
            @endif
            <div class="rr-ticket-sea" aria-hidden="true"><x-sea-scene layer="back"/><x-sailboat/><x-sea-scene layer="front"/></div>
        </div>
        <div class="rr-ticket-body">
            <div class="rr-card-top">
                <x-certificate-art/>
                <div class="min-w-0">
                    <span class="rr-card-ref">Request #{{ $reservation->id }}</span>
                    <h2 id="qr-ticket-heading" class="rr-ticket-title">{{ $reservation->service->name }}</h2>
                    <x-ui.status-badge :status="$reservation->status"/>
                </div>
            </div>
            @if($steps = $presenter->progress($ticket))<x-request-progress :steps="$steps" :total="$presenter->flowLength()"/>@endif
            <div class="rr-appt">
                <span class="rr-date-chip is-lg" aria-hidden="true"><small>{{ $date->format('M') }}</small>{{ $date->format('j') }}</span>
                <div class="min-w-0"><b><time datetime="{{ $date->toDateString() }}">{{ $date->format('l, F j, Y') }}</time></b><span>{{ $presenter->session($ticket) }}</span></div>
            </div>
            <dl class="rr-ticket-facts">
                <div><dt><x-app-icon name="pin"/>Where</dt><dd>Barangay Calayo hall, Nasugbu, Batangas</dd></div>
                <div><dt><x-app-icon name="qr"/>Issued</dt><dd>{{ $ticket->generated_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</dd></div>
            </dl>
            @if($state['active'])
                <ul class="rr-bring" aria-label="What to bring">
                    <li><x-app-icon name="account"/>Bring a valid ID.</li>
                    <li><x-app-icon name="cash"/>Pay any fee and pick up at the barangay hall.</li>
                </ul>
            @endif
            <p class="rr-ticket-note"><x-app-icon name="lock"/><span>Show this QR at the barangay hall. Keep it private; it is linked to your request.</span></p>
        </div>
    </article>
    <div class="rr-ticket-actions">
        @if($state['active'])<button type="button" class="btn btn-primary" data-ticket-print><x-app-icon name="print"/>Print ticket</button>@endif
        <a href="{{ route('resident.reservations.show', $reservation) }}" class="btn btn-secondary">View request details</a>
    </div>
</div>
@endsection
