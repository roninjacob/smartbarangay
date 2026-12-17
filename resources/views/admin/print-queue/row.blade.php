{{-- One request of the print list ($row: PrintQueuePresenter). Its Print button is there whenever nothing locks it. --}}
<li class="pq-row u-spot ui-tile" data-print-row="{{ $row['id'] }}">
    <x-resident-avatar :user="$row['user']" :initials="true"/>
    <div class="pq-who">
        <a href="{{ $row['url'] }}">{{ $row['name'] }}</a>
        <span>{{ $row['service'] }} · #{{ $row['id'] }}</span>
        <span>{{ $row['time'] }}</span>
        @if($row['block'])<span class="pq-why"><x-app-icon name="lock"/><span>{{ $row['block'] }}@if($row['fixUrl']) <a href="{{ $row['fixUrl'] }}">Open Settings</a>@endif</span></span>@endif
    </div>
    <div class="pq-state">
        <x-ui.badge :tone="$row['badge']['tone']" :icon="$row['badge']['icon']">{{ $row['badge']['label'] }}</x-ui.badge>
        <x-ui.status-badge :status="$row['status']"/>
    </div>
    @if($row['printUrl'])
        <form method="POST" action="{{ $row['printUrl'] }}">@csrf<button @class(['btn btn-sm', 'btn-primary' => $primary, 'btn-secondary' => ! $primary]) type="submit" aria-label="{{ $row['printLabel'] }} the certificate of {{ $row['name'] }}, request {{ $row['id'] }}"><x-app-icon name="print"/>{{ $row['printLabel'] }}</button></form>
    @else
        <a class="btn btn-sm btn-ghost" href="{{ $row['url'] }}" aria-label="Open request {{ $row['id'] }}">Open<x-app-icon name="arrow"/></a>
    @endif
</li>
