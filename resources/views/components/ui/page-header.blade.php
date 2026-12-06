@props(['subtitle' => null])
{{-- Page header: a one-line subtitle with optional actions on the right; the page H1 lives in the topbar. --}}
<div {{ $attributes->class(['rv-intro', 'ui-page-header']) }}>
    @if($subtitle)<p class="rv-intro-text">{{ $subtitle }}</p>@endif
    @isset($actions)<div class="rv-intro-actions">{{ $actions }}</div>@endisset
</div>
