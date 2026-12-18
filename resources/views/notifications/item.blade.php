{{--
    Isang notification sa notifications page (galing sa NotificationFeedPresenter::item): category icon,
    category, relative time, title na may unread dot, message, tapos "Open …" at, habang unread, "Mark as
    read".
--}}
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
            @if($item['askComing'])<form class="sb-ask" method="POST" action="{{ $item['askComing'] }}">@csrf<button class="btn btn-sm btn-primary" type="submit" name="coming" value="1"><x-app-icon name="check"/>I'll be there</button><button class="btn btn-sm btn-secondary" type="submit" name="coming" value="0">I can't make it</button></form>@endif
            <form method="POST" action="{{ $item['openUrl'] }}">@csrf<button class="btn btn-sm btn-secondary" type="submit" aria-label="{{ $item['openLabel'] }}: {{ $item['title'] }}">{{ $item['openLabel'] }}<x-app-icon name="arrow"/></button></form>
            @if($item['unread'])<form method="POST" action="{{ $item['readUrl'] }}">@csrf<button class="btn btn-sm btn-ghost nf-read" type="submit" aria-label="Mark {{ $item['title'] }} as read"><x-app-icon name="check"/>Mark as read</button></form>@endif
        </div>
    </div>
</article>
