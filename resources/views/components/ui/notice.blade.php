{{-- Notice / alert row for the attention panels and the residency review box. Severity: urgent, action, info or success. --}}
@props(['severity' => 'info', 'icon' => 'status', 'title', 'count' => null, 'reason' => null, 'href' => null, 'action' => null, 'headingLevel' => 3])
@php($severityLabel = ['urgent' => 'Urgent', 'action' => 'Action needed', 'info' => 'For your information', 'success' => 'Done'][$severity] ?? 'Notice')
<article {{ $attributes->class(['sb-notice', 'is-'.$severity]) }} data-notice="{{ $severity }}">
    <span class="sb-notice-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>
    <div class="sb-notice-body">
        <h{{ $headingLevel }} class="sb-notice-title"><span class="visually-hidden">{{ $severityLabel }}: </span>@if($count !== null)<span class="sb-notice-count">{{ number_format($count) }}</span>@endif<span>{{ $title }}</span></h{{ $headingLevel }}>
        @if($reason)<p class="sb-notice-reason">{{ $reason }}</p>@endif
        {{ $slot }}
    </div>
    @if($href && $action)<a class="btn btn-sm sb-notice-action" href="{{ $href }}">{{ $action }} <x-app-icon name="arrow"/></a>@endif
</article>
