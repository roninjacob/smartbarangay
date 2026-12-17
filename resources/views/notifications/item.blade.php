{{-- One notification on the notifications page (data from NotificationFeedPresenter::item): category icon, category,
     relative time, title with the unread dot, message, then "Open …" and, while unread, "Mark as read". --}}
<article @class(['nf-item', 'is-unread' => $item['unread'], 'cat-'.($item['category']?->value ?? 'other')]) @if($item['category']) data-notification-category="{{ $item['category']->value }}" @endif>
    <span class="nf-icon" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span>
    <div class="nf-body">
        <div class="nf-meta">
            @if($item['category'])<span class="nf-cat">{{ $item['category']->label() }}</span>@endif
            <time datetime="{{ $item['time']->toIso8601String() }}" title="{{ $item['exact'] }}">{{ $item['when'] }}</time>
        </div>
        <h3 class="nf-title">{{ $item['title'] }}@if($item['unread'])<span class="nf-dot" aria-hidden="true"></span><span class="visually-hidden"> (unread)</span>@endif</h3>
        <p class="nf-msg">{{ $item['message'] }}</p>
        <div class="nf-actions">
            @foreach($item['bookAgain'] as $link)<a class="btn btn-sm btn-primary" href="{{ $link['url'] }}">{{ $link['label'] }}<x-app-icon name="arrow"/></a>@endforeach
            <form method="POST" action="{{ $item['openUrl'] }}">@csrf<button class="btn btn-sm btn-secondary" type="submit" aria-label="{{ $item['openLabel'] }}: {{ $item['title'] }}">{{ $item['openLabel'] }}<x-app-icon name="arrow"/></button></form>
            @if($item['unread'])<form method="POST" action="{{ $item['readUrl'] }}">@csrf<button class="btn btn-sm btn-ghost nf-read" type="submit" aria-label="Mark {{ $item['title'] }} as read"><x-app-icon name="check"/>Mark as read</button></form>@endif
        </div>
    </div>
</article>
