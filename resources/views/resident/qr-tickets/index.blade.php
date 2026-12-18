{{-- QR tickets page ng resident. --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    QR tickets: isang card bawat ticket na may request, appointment at status. Data: ResidentTicketPresenter.
--}}
<x-ui.page-hero heading-id="tickets-heading" eyebrow="QR tickets" icon="qr" title="Show your ticket, claim your document" text="Tickets are issued after approval. Keep them private." art="greeting"/>

@if($tickets->total() === 0)
    <x-ui.card class="rr-empty-card">
        <x-ui.empty-state title="No QR tickets yet" icon="qr">
            <p>QR tickets are issued after an eligible reservation is approved.</p>
            <a href="{{ route('resident.reservations.index') }}" class="btn btn-secondary">Go to My Requests</a>
        </x-ui.empty-state>
    </x-ui.card>
@elseif($tickets->isEmpty())
    <x-ui.card class="rr-empty-card">
        <x-ui.empty-state title="No tickets on this page"><p>Return to the first page to see your tickets.</p><a href="{{ route('resident.qr-tickets.index') }}" class="btn btn-secondary">Back to first page</a></x-ui.empty-state>
    </x-ui.card>
@else
    <ul class="rr-ticket-list">
        @foreach($tickets as $ticket)
            @php($card = $presenter->card($ticket))
            <li>
                <article @class(['rr-ticket-card', 'u-spot', 'is-historical' => $card['historical']]) aria-labelledby="ticket-{{ $card['id'] }}" data-reveal>
                    <span class="rr-ticket-card-qr" aria-hidden="true"><x-app-icon name="qr"/></span>
                    <div class="rr-ticket-card-body">
                        <div class="rr-card-top">
                            <span class="min-w-0"><span class="rr-card-ref">Request #{{ $card['request'] }}</span><strong class="rr-card-title" id="ticket-{{ $card['id'] }}">{{ $card['service'] }}</strong></span>
                            <x-ui.status-badge :status="$card['status']"/>
                        </div>
                        <p class="rr-ticket-when"><x-app-icon name="calendar"/><span><time datetime="{{ $card['date']->toDateString() }}">{{ $card['date']->format('D, M j, Y') }}</time> · {{ $card['session'] }}</span></p>
                        <div class="rr-ticket-card-foot">
                            <small>@if($card['historical'])Historical ticket · Request completed @else Issued {{ $card['issued']->timezone('Asia/Manila')->format('M j, Y') }}@endif</small>
                            <a href="{{ $card['url'] }}" @class(['btn btn-sm', 'btn-primary' => ! $card['historical'], 'btn-secondary' => $card['historical']]) aria-label="Open ticket for request #{{ $card['request'] }}">Open ticket<x-app-icon name="arrow"/></a>
                        </div>
                    </div>
                </article>
            </li>
        @endforeach
    </ul>
    <div class="rv-pagination"><span class="app-note">Showing {{ $tickets->firstItem() }}–{{ $tickets->lastItem() }} of {{ $tickets->total() }} tickets</span>{{ $tickets->links('pagination.civic') }}</div>
@endif
@endsection
