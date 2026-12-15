{{-- One conversation ($conversation: MessageThreadPresenter), the same card for the resident and the office. The page
     shows every message; message-thread.js adds new ones while the page is visible. Text is always escaped. --}}
<x-ui.card icon="mail" :title="$conversation->title()" heading-id="messages-heading" id="messages" :subtitle="$conversation->subtitle()" class="msg-card" data-reveal
    data-message-thread="{{ $conversation->url() }}" data-last-id="{{ $conversation->lastId() }}">
    @if($conversation->newCount() > 0)
        <x-slot:actions><x-ui.badge tone="danger" icon="bell" data-message-new>{{ $conversation->newCount() }} new</x-ui.badge></x-slot:actions>
    @endif
    <ol class="msg-list" aria-label="Messages, oldest first" aria-live="polite" tabindex="0" data-message-list @if($conversation->lastId() === 0) hidden @endif>
        @foreach($conversation->rows() as $row)
            <li @class(['msg', 'is-mine' => $row['mine'], 'is-new' => $row['new']]) data-message-id="{{ $row['id'] }}">
                <p class="msg-meta"><b>{{ $row['author'] }}</b> <time datetime="{{ $row['iso'] }}">{{ $row['time'] }}</time></p>
                <p class="msg-body">@foreach($row['parts'] as $part)@if($part['href'])<a href="{{ $part['href'] }}" rel="noopener">{{ $part['text'] }}</a>@endif{{ $part['href'] ? '' : $part['text'] }}@endforeach</p>
            </li>
        @endforeach
    </ol>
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
                <p class="form-text" id="message-help">Plain text, up to {{ number_format(\App\Models\Message::BODY_LENGTH) }} characters.<span data-message-count></span></p>
                <button type="submit" class="btn btn-primary" data-saving-label="Sending…"><x-app-icon name="mail"/>Send message</button>
            </div>
        </form>
    @endif
    @if($conversation->canMarkHandled())
        <form method="POST" action="{{ $conversation->handledUrl() }}" class="msg-handled">@csrf<button type="submit" class="btn btn-ghost btn-sm"><x-app-icon name="check"/>No reply needed</button></form>
    @endif
</x-ui.card>
