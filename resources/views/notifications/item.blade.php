@php
    $content = $notification->data;
    $unread = $notification->read_at === null;
    $notificationRoute = auth()->user()->role->value.'.notifications.';
    $group = \App\Enums\NotificationCategory::forType($notification->type);
    $tone = match($content['category'] ?? 'status_update') { 'success', 'completion', 'confirmation' => 'tone-success', 'payment' => 'tone-payment', 'action_required', 'important_status' => 'tone-attention', default => '' };
    $isAccount = in_array($notification->type, [...\App\Services\AccountNotifications::RESIDENT_TYPES, ...\App\Services\AccountNotifications::ADMIN_TYPES], true);
    $openLabel = $notification->type === \App\Services\ScheduledNotifications::ADMIN_DAILY_SUMMARY ? 'Open dashboard'
        : ($isAccount ? (auth()->user()->role === \App\Enums\UserRole::Admin ? 'Open account' : 'Open profile') : 'Open request');
@endphp
<article @class(['notification-item', $group ? 'cat-'.$group->value : $tone, 'is-unread' => $unread, 'is-compact' => $compact]) @if($group) data-notification-category="{{ $group->value }}" @endif>
    <span class="notification-symbol" aria-hidden="true"><x-app-icon :name="$group?->icon() ?? 'status'"/></span>
    <div class="notification-body">
        @if($group)<span class="notification-category">{{ $group->label() }}</span>@endif
        <div class="notification-title"><h2>{{ $content['title'] ?? 'Notification' }}</h2>@if($unread)<span class="notification-unread">Unread</span>@else<span class="notification-read">Read</span>@endif</div>
        <p>{{ $content['message'] ?? 'Open this notification to review your request.' }}</p>
        <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->copy()->timezone('Asia/Manila')->format('M j, Y · g:i A') }} PHT</time>
        <div class="notification-actions">
            <form method="POST" action="{{ route($notificationRoute.'open', $notification->id) }}">@csrf<button class="btn btn-sm {{ $compact ? 'btn-link' : 'btn-outline-primary' }}" type="submit" aria-label="Open {{ $content['title'] ?? 'notification' }}">{{ $openLabel }} <x-app-icon name="arrow"/></button></form>
            @if($unread && !$compact)<form method="POST" action="{{ route($notificationRoute.'read', $notification->id) }}">@csrf<button class="btn btn-sm btn-secondary" type="submit" aria-label="Mark {{ $content['title'] ?? 'notification' }} as read">Mark as read</button></form>@endif
        </div>
    </div>
</article>
