{{-- Notifications page. --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    Notifications (Admin at Resident): read-state at category chips na may bilang, listahan na naka-group
    bawat araw (Today, Yesterday, Earlier), "Mark all as read", pagination at empty state bawat filter. Data:
    NotificationFeedPresenter ($feed, $groups, $chips, $emptyState).
--}}
<x-ui.page-hero heading-id="updates-heading" eyebrow="Updates" icon="bell" :title="$feed->headline()" art="updates" :text="$feed->subtitle()">
    @if($chips['read'][1]['count'] > 0)
        <x-slot:actions>
            <form method="POST" action="{{ $feed->readAllUrl() }}">@csrf<button type="submit" class="btn btn-primary"><x-app-icon name="check"/>Mark all as read</button></form>
        </x-slot:actions>
    @endif
</x-ui.page-hero>

<div class="nf-toolbar">
    <nav aria-label="Filter notifications">
        <ul class="rv-chips">
            @foreach($chips['read'] as $chip)
                <li><a class="rv-chip" href="{{ $chip['url'] }}" @if($chip['current']) aria-current="true" @endif>@if($chip['dot'])<span class="rv-chip-dot" aria-hidden="true"></span>@endif{{ $chip['label'] }} <span class="rv-status-tab-count">{{ number_format($chip['count']) }}</span></a></li>
            @endforeach
        </ul>
    </nav>
    <nav aria-label="Notification categories">
        <ul class="rv-chips nf-categories">
            @foreach($chips['categories'] as $chip)
                <li><a class="rv-chip" href="{{ $chip['url'] }}" @if($chip['current']) aria-current="true" @endif data-notification-chip="{{ $chip['key'] }}">@if($chip['icon'])<x-app-icon :name="$chip['icon']"/>@endif{{ $chip['label'] }} <span class="rv-status-tab-count">{{ number_format($chip['count']) }}</span></a></li>
            @endforeach
        </ul>
    </nav>
</div>

@if($groups === [])
    <x-ui.card class="nf-empty-card">
        <x-ui.empty-state :title="$emptyState['title']" illustration="inbox" :heading-level="2">
            <p>{{ $emptyState['text'] }}</p>
            @if($notifications->currentPage() > 1)<a class="btn btn-secondary" href="{{ $feed->indexUrl() }}">Back to first page</a>@endif
        </x-ui.empty-state>
    </x-ui.card>
@else
    <div class="nf-days">
        @foreach($groups as $day => $items)
            <section class="nf-day" data-reveal aria-labelledby="nf-day-{{ $loop->index }}">
                <h2 class="nf-day-title" id="nf-day-{{ $loop->index }}">{{ $day }}</h2>
                <ul class="nf-list">
                    @foreach($items as $item)
                        <li>@include('notifications.item', ['item' => $item])</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
@endif
<div class="rv-pagination">{{ $notifications->links('pagination.civic', ['showSummary' => true]) }}</div>
@endsection
