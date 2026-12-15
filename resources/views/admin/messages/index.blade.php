@extends('layouts.authenticated')
@section('dashboard')
{{-- Every conversation with a resident: unread first, then those waiting for an office reply. Data: MessageInboxPresenter. --}}
<x-ui.page-hero heading-id="messages-page-heading" eyebrow="Daily work" icon="mail" title="Questions and answers with residents" art="requests"
    text="Each conversation belongs to one request or to a resident's residency review. Open it to read and reply."/>

<nav class="rv-chips msg-filters" aria-label="Filter conversations">
    @foreach($inbox->chips() as $chip)
        <a class="rv-chip" href="{{ $chip['url'] }}" @if($chip['current']) aria-current="true" @endif data-message-filter="{{ $chip['key'] }}">{{ $chip['label'] }} <span class="rv-status-tab-count">{{ number_format($chip['count']) }}</span></a>
    @endforeach
</nav>

<section class="ui-card is-flush msg-inbox" aria-label="Conversations">
    @if($threads->isEmpty())
        <x-ui.empty-state :title="$inbox->emptyState()['title']" icon="mail"><p>{{ $inbox->emptyState()['text'] }}</p></x-ui.empty-state>
    @else
        <ul class="msg-threads">
            @foreach($inbox->rows() as $row)
                <li @class(['msg-thread', 'is-unread' => $row['unread'] > 0]) data-message-row="{{ $row['id'] }}">
                    <x-resident-avatar :user="$row['resident']" :initials="true"/>
                    <div class="msg-thread-text">
                        <h3><a href="{{ $row['url'] }}">{{ $row['resident']->name }}</a></h3>
                        <p class="msg-thread-about"><x-app-icon :name="$row['icon']"/>{{ $row['about'] }}</p>
                        <p class="msg-thread-excerpt">{{ $row['excerpt'] }}</p>
                    </div>
                    <div class="msg-thread-state">
                        <time datetime="{{ $row['time']->toIso8601String() }}">{{ $row['time']->format('M j, g:i A') }}</time>
                        @if($row['unread'] > 0)<x-ui.badge tone="danger" icon="bell">{{ $row['unread'] }} unread</x-ui.badge>@endif
                        @if($row['awaiting'])
                            <x-ui.badge tone="warn" icon="clock">Awaiting reply</x-ui.badge>
                            <form method="POST" action="{{ route('admin.messages.handled', $row['id']) }}">@csrf<button type="submit" class="btn btn-ghost btn-sm" aria-label="No reply needed for {{ $row['resident']->name }}, {{ $row['about'] }}">No reply needed</button></form>
                        @elseif($row['closed'])
                            <x-ui.badge icon="lock">Closed</x-ui.badge>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@if($threads->hasPages())<div class="rv-pagination"><span class="app-note">Showing {{ $threads->firstItem() }}–{{ $threads->lastItem() }} of {{ $threads->total() }} conversations</span>{{ $threads->links('pagination.civic') }}</div>@endif
@endsection
