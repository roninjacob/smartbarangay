{{--
    Attention item: bilog na icon tile at bilang, title, isang linyang reason, at "Open list" button.
    Nakasulat para sa screen readers ang severity (urgent, action, info, success) at ipinapakita ng icon tile,
    hindi kulay lang.
--}}
@props(['severity' => 'info', 'icon' => 'status', 'title', 'count' => null, 'reason' => null, 'href' => null, 'action' => null, 'headingLevel' => 3])
@php($severityLabel = ['urgent' => 'Urgent', 'action' => 'Action needed', 'info' => 'For your information', 'success' => 'Done'][$severity] ?? 'Notice')
<article {{ $attributes->class(['sb-notice', 'u-spot', 'is-'.$severity]) }} data-notice="{{ $severity }}">
    <div class="sb-notice-top">
        <span class="sb-notice-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>
        @if($count !== null)<span class="sb-notice-count">{{ number_format($count) }}</span>@endif
    </div>
    <h{{ $headingLevel }} class="sb-notice-title"><span class="visually-hidden">{{ $severityLabel }}: </span>{{ $title }}</h{{ $headingLevel }}>
    @if($reason)<p class="sb-notice-reason">{{ $reason }}</p>@endif
    {{ $slot }}
    @if($href && $action)<a class="btn btn-secondary btn-sm sb-notice-action" href="{{ $href }}">{{ $action }}<x-app-icon name="arrow"/></a>@endif
</article>
