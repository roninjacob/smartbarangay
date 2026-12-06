@extends('layouts.authenticated')
@section('dashboard')
@php
    $notificationRoute = auth()->user()->role->value.'.notifications.';
    $groups = $notifications->getCollection()->groupBy(fn ($n) => $n->created_at->copy()->timezone('Asia/Manila')->isToday() ? 'Today' : 'Earlier');
@endphp
<x-ui.page-header subtitle="Updates about your {{ auth()->user()->role->value === 'admin' ? 'Residents’ requests' : 'requests' }}. Read notifications stay in your history."/>
<section class="dashboard-panel notification-history" aria-label="Notification history">
    <div class="ac-notif-toolbar">
        <div>
            <nav aria-label="Filter notifications">
                <ul class="rv-chips">
                    <li><a class="rv-chip" href="{{ route($notificationRoute.'index', array_filter(['filter' => 'all', 'category' => $category?->value])) }}" @if($filter === 'all') aria-current="page" @endif>All</a></li>
                    <li><a class="rv-chip" href="{{ route($notificationRoute.'index', array_filter(['filter' => 'unread', 'category' => $category?->value])) }}" @if($filter === 'unread') aria-current="page" @endif><span class="rv-chip-dot" aria-hidden="true"></span>Unread</a></li>
                </ul>
            </nav>
            <nav aria-label="Notification categories" class="ac-notif-categories">
                <ul class="rv-chips">
                    <li><a class="rv-chip" href="{{ route($notificationRoute.'index', ['filter' => $filter]) }}" @if($category === null) aria-current="page" @endif>All categories</a></li>
                    @foreach($categories as $option)
                        <li><a class="rv-chip" href="{{ route($notificationRoute.'index', ['filter' => $filter, 'category' => $option->value]) }}" @if($category === $option) aria-current="page" @endif><x-app-icon :name="$option->icon()"/>{{ $option->label() }}</a></li>
                    @endforeach
                </ul>
            </nav>
        </div>
        <form method="POST" action="{{ route($notificationRoute.'read-all') }}">@csrf<button type="submit" class="btn btn-outline-secondary btn-sm"><x-app-icon name="check"/> Mark all as read</button></form>
    </div>
    @forelse($groups as $label => $items)
        <div class="ac-notif-group">
            <h2>{{ $label }}</h2>
            <ul class="ac-notif-list">
                @foreach($items as $notification)
                    <li>@include('notifications.item', ['compact' => false])</li>
                @endforeach
            </ul>
        </div>
    @empty
        <x-ui.empty-state illustration="inbox" :heading-level="2" class="notification-empty">
            <x-slot:title>{{ $filter === 'unread' ? "You're all caught up." : 'No notifications yet.' }}</x-slot:title>
            <p>{{ $category ? 'Nothing in '.$category->label().' yet. Choose All categories to see every update.' : ($filter === 'unread' ? 'You have no unread notifications. Your read updates remain in All.' : 'New request updates will appear here.') }}</p>
        </x-ui.empty-state>
    @endforelse
    <div class="ac-notif-pagination">{{ $notifications->links('pagination.civic', ['showSummary' => true]) }}</div>
</section>
@endsection
