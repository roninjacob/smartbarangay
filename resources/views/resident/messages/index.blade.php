@extends('layouts.authenticated')
@section('dashboard')
{{-- Every conversation of this resident with the office, unread first. A row opens the conversation on its request or
     profile page, which also marks it as read. Data: ResidentMessagesPresenter. --}}
<x-ui.page-hero heading-id="messages-page-heading" eyebrow="Messages" icon="chat" title="Your messages with the barangay office" art="messages"
    text="Each conversation is about one request or your residency review. Open it to read and reply."/>

@if($threads->total() === 0)
    <x-ui.card class="rr-empty-card">
        <x-ui.empty-state title="No messages yet" illustration="chat">
            <p>You can message the office from any of your requests or your residency review.</p>
            <div class="msg-empty-actions">
                <a href="{{ route('resident.reservations.index') }}" class="btn btn-primary">Go to My Requests</a>
                <a href="{{ route('resident.profile.edit') }}#messages" class="btn btn-secondary">Open Profile</a>
            </div>
        </x-ui.empty-state>
    </x-ui.card>
@else
    <section class="ui-card is-flush msg-inbox" aria-label="Conversations">
        <ul class="msg-threads">
            @foreach($inbox->rows() as $row)
                <li @class(['msg-thread', 'is-unread' => $row['unread'] > 0]) data-message-row="{{ $row['id'] }}">
                    <span class="msg-thread-icon" aria-hidden="true"><x-app-icon :name="$row['icon']"/></span>
                    <div class="msg-thread-text">
                        <h3><a href="{{ $row['url'] }}">{{ $row['title'] }}</a></h3>
                        <p class="msg-thread-excerpt is-one-line">{{ $row['excerpt'] }}</p>
                    </div>
                    <div class="msg-thread-state">
                        <time datetime="{{ $row['iso'] }}">{{ $row['time'] }}</time>
                        @if($row['unread'] > 0)<x-ui.badge tone="danger" icon="bell">{{ $row['unread'] }} unread</x-ui.badge>@endif
                        @if($row['closed'])<x-ui.badge icon="lock">Closed</x-ui.badge>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
    @if($threads->hasPages())<div class="rv-pagination"><span class="app-note">Showing {{ $threads->firstItem() }}–{{ $threads->lastItem() }} of {{ $threads->total() }} conversations</span>{{ $threads->links('pagination.civic') }}</div>@endif
@endif
@endsection
