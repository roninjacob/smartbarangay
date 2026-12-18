@props(['title', 'subtitle' => null])
{{-- Chart card: takeaway ang heading; sinasabi ng subtitle kung ano ang sinusukat. --}}
<article {{ $attributes->class(['ui-card', 'chart-card', 'u-lift']) }}>
    <h3 class="chart-card-title">{{ $title }}</h3>
    @if($subtitle)<p class="ui-card-sub">{{ $subtitle }}</p>@endif
    {{ $slot }}
</article>
