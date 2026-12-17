{{-- Topbar bell (mockup .icon-btn + dot) and its menu: "Notifications" with "Mark all as read", the five newest
     (category icon, title, one-line message, relative time, unread dot), "View all notifications", or an empty state.
     Data: the bell composer ($notificationUnreadCount, $notificationMenu, $notificationFeed). Bootstrap's dropdown
     closes it on Escape and outside clicks and moves focus with the arrow keys; notification-live.js keeps the count. --}}
<div class="dropdown notification-dropdown" data-notification-live data-summary-url="{{ route(auth()->user()->role->value.'.notifications.summary') }}" data-since="{{ now('UTC')->toIso8601String() }}">
    <button class="notification-bell btn" type="button" id="notification-bell" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="outside" aria-expanded="false" aria-controls="notification-preview" aria-haspopup="true" aria-label="Notifications, {{ $notificationUnreadCount }} unread">
        <x-app-icon name="bell"/>
        @if($notificationUnreadCount > 0)<span class="notification-count" aria-hidden="true">{{ $notificationUnreadCount > 99 ? '99+' : $notificationUnreadCount }}</span>@endif
    </button>
    <div class="dropdown-menu dropdown-menu-end notification-preview" id="notification-preview" aria-labelledby="notification-bell">
        <div class="nf-menu-head scene-sky">
            <span class="nf-menu-bell" aria-hidden="true"><x-app-icon name="bell"/></span>
            <div class="nf-menu-title"><strong>Notifications</strong><span data-notification-unread-label>{{ $notificationUnreadCount }} unread</span></div>
            @if($notificationUnreadCount > 0)
                <form method="POST" action="{{ $notificationFeed->readAllUrl() }}">@csrf<button type="submit" class="btn btn-ghost btn-sm nf-menu-readall"><x-app-icon name="check"/>Mark all as read</button></form>
            @endif
        </div>
        @if($notificationMenu === [])
            <div class="nf-menu-empty"><span class="nf-menu-empty-icon" aria-hidden="true"><x-app-icon name="bell"/></span><b>No notifications yet.</b><small>Updates about your requests will show here.</small></div>
        @else
            <ul class="nf-menu-list">
                @foreach($notificationMenu as $item)
                    <li>
                        <form method="POST" action="{{ $item['openUrl'] }}">
                            @csrf
                            <button type="submit" @class(['dropdown-item', 'nf-menu-item', 'is-unread' => $item['unread'], 'cat-'.($item['category']?->value ?? 'other')]) @if($item['category']) data-notification-category="{{ $item['category']->value }}" @endif>
                                <span class="nf-icon" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span>
                                <span class="nf-menu-text">
                                    <b>{{ $item['title'] }}</b>
                                    <small>{{ $item['message'] }}</small>
                                    <time datetime="{{ $item['time']->toIso8601String() }}" title="{{ $item['exact'] }}">{{ $item['when'] }}</time>
                                </span>
                                @if($item['unread'])<span class="nf-dot" aria-hidden="true"></span><span class="visually-hidden">Unread.</span>@endif
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="nf-menu-all" href="{{ $notificationFeed->indexUrl() }}">View all notifications<x-app-icon name="arrow"/></a>
    </div>
</div>
