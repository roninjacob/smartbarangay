{{-- My Requests page ng resident. --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    My Requests: iisang page na lang ang dating "My Reservations" at "Request Status". Active muna, tapos
    past; nagsasala ang chips ayon sa grupo. Data: ResidentRequestListPresenter.
--}}
<x-ui.page-hero heading-id="requests-heading" eyebrow="My Requests" icon="inbox" title="Follow every document you asked for" text="Every request you have made. Open one to see where it is." art="requests">
    <x-slot:actions><a href="{{ route('resident.reservations.create') }}" class="btn btn-primary"><x-app-icon name="plus"/>New request</a></x-slot:actions>
</x-ui.page-hero>

@if($list->hasAny())
    <div class="rr-toolbar" data-reveal>
        <nav class="rv-chips rr-chips" aria-label="Filter your requests">
            @foreach($list->chips() as $chip)
                <a class="rv-chip" href="{{ $chip['url'] }}" @if($chip['current']) aria-current="true" @endif data-request-chip="{{ $chip['key'] }}">{{ $chip['label'] }} <span class="rv-status-tab-count">{{ number_format($chip['count']) }}</span></a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('resident.reservations.index') }}" class="rr-search" role="search">
            @if(! in_array($list->view(), ['', 'all'], true))<input type="hidden" name="view" value="{{ $list->view() }}">@endif
            <label for="request-search" class="visually-hidden">Find a request by service or number</label>
            <x-app-icon name="search"/>
            <input id="request-search" type="search" name="search" class="form-control" maxlength="100" placeholder="Service or request number" value="{{ $list->search() }}">
            <button class="btn btn-secondary" type="submit">Find</button>
        </form>
    </div>
@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if($reservations->total() === 0)
    <x-ui.card class="rr-empty-card">
        @if($list->isFiltered())
            <x-ui.empty-state title="No matching requests" illustration="documents">
                <p>Try another filter or search word.</p>
                <a href="{{ route('resident.reservations.index') }}" class="btn btn-secondary">Show all requests</a>
            </x-ui.empty-state>
        @else
            <x-ui.empty-state title="No requests yet" illustration="inbox">
                <p>Request a barangay document in a few steps. You can follow it here.</p>
                <a href="{{ route('resident.reservations.create') }}" class="btn btn-primary btn-lg"><x-app-icon name="plus"/>New request</a>
            </x-ui.empty-state>
        @endif
    </x-ui.card>
@elseif($reservations->isEmpty())
    <x-ui.card class="rr-empty-card">
        <x-ui.empty-state title="No requests on this page"><p>Return to the first page to see your requests.</p><a href="{{ route('resident.reservations.index') }}" class="btn btn-secondary">Back to first page</a></x-ui.empty-state>
    </x-ui.card>
@else
    @foreach($list->sections() as $section)
        <section class="rr-section" aria-labelledby="{{ $section['id'] }}">
            <h2 class="rr-section-title" id="{{ $section['id'] }}">{{ $section['title'] }} <span class="rr-section-count">{{ count($section['cards']) }}</span></h2>
            <ul class="rr-list">
                @foreach($section['cards'] as $card)
                    <li>
                        <a class="rr-card tone-{{ $card['status']->value }} u-spot" href="{{ $card['url'] }}" aria-label="Open request #{{ $card['id'] }}, {{ $card['service'] }}, {{ $card['status']->label() }}" data-reveal>
                            <span class="rr-card-top">
                                <x-certificate-art/>
                                <span class="min-w-0"><span class="rr-card-ref">Request #{{ $card['id'] }}</span><strong class="rr-card-title">{{ $card['service'] }}</strong><x-ui.status-badge :status="$card['status']"/></span>
                            </span>
                            <span class="rr-when">
                                <span class="rr-date-chip" aria-hidden="true"><small>{{ $card['date']->format('M') }}</small>{{ $card['date']->format('j') }}</span>
                                <span class="min-w-0"><b><time datetime="{{ $card['date']->toDateString() }}">{{ $card['date']->format('D, M j, Y') }}</time></b><span>{{ $card['session'] }}</span></span>
                            </span>
                            @if($card['unread'] > 0)<span class="rr-unread" data-unread-messages><x-app-icon name="chat"/>{{ $card['unread'] }} new {{ $card['unread'] === 1 ? 'message' : 'messages' }} from the office</span>@endif
                            @if($card['progress'])
                                <x-request-progress :steps="$card['progress']" :total="$list->flowLength()"/>
                            @endif
                            <span class="rr-next"><x-app-icon name="info"/><span>{{ $card['next'] }}</span></span>
                            <span class="rr-card-foot">
                                <small>Submitted <time datetime="{{ $card['submitted']->toIso8601String() }}">{{ $card['submitted']->timezone('Asia/Manila')->format('M j, Y') }}</time></small>
                                <span class="rr-open" aria-hidden="true">Open<x-app-icon name="arrow"/></span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
    <div class="rv-pagination"><span class="app-note">Showing {{ $reservations->firstItem() }}–{{ $reservations->lastItem() }} of {{ $reservations->total() }} requests</span>{{ $reservations->links('pagination.civic') }}</div>
@endif
@endsection
