@props(['title', 'subtitle' => null])
{{-- Chart card (mockup .chart-card): the heading states the takeaway; the subtitle says what is measured. --}}
<article {{ $attributes->class(['ui-card', 'chart-card', 'u-lift']) }}>
    <h3 class="chart-card-title">{{ $title }}</h3>
    @if($subtitle)<p class="ui-card-sub">{{ $subtitle }}</p>@endif
    {{ $slot }}
</article>
