@props(['chart', 'label'])
{{-- Horizontal bar chart (mockup screen 3, "requests by service"): the leader is solid, the others a light tint. --}}
<svg {{ $attributes->class('chart') }} viewBox="0 0 560 {{ $chart['height'] }}" role="img" aria-label="{{ $label }}: {{ $chart['summary'] }}">
    @foreach($chart['bars'] as $bar)
        <text x="178" y="{{ $bar['y'] + 19 }}" text-anchor="end" class="chart-name">{{ $bar['name'] }}</text>
        <rect class="hbar" x="190" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="28" rx="7" fill="{{ $bar['leader'] ? 'var(--ds-c1)' : 'color-mix(in srgb, var(--ds-c1) 42%, var(--ds-surface))' }}" style="transition-delay: {{ $bar['delay'] }}ms"><title>{{ $bar['title'] }}</title></rect>
        <text class="val" x="{{ 198 + $bar['width'] }}" y="{{ $bar['y'] + 19 }}">{{ $bar['display'] }}</text>
    @endforeach
</svg>
