{{--
    Isang conversation ($conversation: MessageThreadPresenter), parehong card para sa resident at office.
    Lahat ng message ay nasa page; nagdadagdag ang message-thread.js ng bago habang kita ang page. Laging
    escaped ang text.
--}}
<x-ui.card icon="mail" :title="$conversation->title()" heading-id="messages-heading" id="messages" :subtitle="$conversation->subtitle()" class="msg-card" data-reveal
    data-message-thread="{{ $conversation->url() }}" data-last-id="{{ $conversation->lastId() }}">
    @if($conversation->newCount() > 0)
        <x-slot:actions><x-ui.badge tone="danger" icon="bell" data-message-new>{{ $conversation->newCount() }} new</x-ui.badge></x-slot:actions>
    @endif
    <div class="msg-scroll">
        <ol class="msg-list" aria-label="Messages, oldest first" aria-live="polite" tabindex="0" data-message-list @if($conversation->lastId() === 0) hidden @endif>
            @foreach($conversation->groupedRows() as $row)
                @if($row['dayLabel'])
                    <li class="msg-day" data-message-day="{{ $row['day'] }}"><span>{{ $row['dayLabel'] }}</span></li>
                @endif
                <li @class(['msg', 'is-mine' => $row['mine'], 'is-new' => $row['new'], 'is-head' => $row['head']]) title="{{ $row['time'] }}"
                    data-message-id="{{ $row['id'] }}" data-author="{{ $row['author'] }}" data-group="{{ $row['group'] }}" data-day="{{ $row['day'] }}">
                    @if($row['head'])
                        <p class="msg-meta"><b>{{ $row['author'] }}</b> <time datetime="{{ $row['iso'] }}">{{ $row['time'] }}</time></p>
                    @endif
                    <p class="msg-body">@foreach($row['parts'] as $part)@if($part['href'])<a href="{{ $part['href'] }}" rel="noopener">{{ $part['text'] }}</a>@endif{{ $part['href'] ? '' : $part['text'] }}@endforeach</p>
                </li>
            @endforeach
        </ol>
        <button type="button" class="msg-jump" data-message-jump hidden>New messages <span aria-hidden="true">↓</span></button>
    </div>
    <div data-message-empty @if($conversation->lastId() > 0) hidden @endif><x-ui.nothing icon="mail">{{ $conversation->emptyText() }}</x-ui.nothing></div>
    <p class="msg-closed" data-message-closed @if($conversation->isOpen()) hidden @endif><x-app-icon name="lock"/><span>{{ $conversation->closedNotice() }}</span></p>
    @if($conversation->isOpen())
        <form method="POST" action="{{ $conversation->url() }}" class="msg-form" data-message-form>
            @csrf
            <label class="form-label" for="message-body">Your message</label>
            <textarea id="message-body" name="body" @class(['form-control', 'is-invalid' => $errors->has('body')]) rows="3" maxlength="{{ \App\Models\Message::BODY_LENGTH }}" required
                placeholder="{{ $conversation->placeholder() }}" aria-describedby="message-help{{ $errors->has('body') ? ' message-error' : '' }}" data-message-body>{{ is_string(old('body')) ? old('body') : '' }}</textarea>
            @error('body')<p class="invalid-feedback d-block" id="message-error">{{ $message }}</p>@enderror
            <div class="msg-form-foot">
                <p class="form-text" id="message-help">Plain text, up to {{ number_format(\App\Models\Message::BODY_LENGTH) }} characters.<span class="msg-keys"> Ctrl + Enter sends.</span></p>
                <span class="msg-count" data-message-count hidden></span>
                <button type="submit" class="btn btn-primary" data-saving-label="Sending…" data-message-send><x-app-icon name="mail"/>Send message</button>
            </div>
        </form>
    @endif
    @if($conversation->canMarkHandled())
        <form method="POST" action="{{ $conversation->handledUrl() }}" class="msg-handled">@csrf<button type="submit" class="btn btn-ghost btn-sm"><x-app-icon name="check"/>No reply needed</button></form>
    @endif
</x-ui.card>
