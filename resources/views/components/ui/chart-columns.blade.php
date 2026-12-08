@props(['chart', 'label'])
{{-- Column chart (mockup screen 3, "requests per month"): the busiest column is solid, the others a light tint.
     The columns grow in when the chart scrolls into view (app-shell.js adds .drawn). Axis titles name both axes. --}}
<svg {{ $attributes->class('chart') }} viewBox="0 0 560 280" role="img" aria-label="{{ $label }}: {{ $chart['summary'] }}">
    <text class="chart-axis" x="44" y="12">{{ $chart['axis']['y'] }}</text>
    <text class="chart-axis" x="296" y="274" text-anchor="middle">{{ $chart['axis']['x'] }}</text>
    @foreach($chart['ticks'] as $tick)
        <line class="gl" x1="44" x2="548" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}"/>
        <text x="34" y="{{ $tick['y'] + 4 }}" text-anchor="end">{{ $tick['label'] }}</text>
    @endforeach
    @foreach($chart['columns'] as $column)
        <rect class="bar" x="{{ $column['x'] }}" y="{{ $column['y'] }}" width="{{ $column['width'] }}" height="{{ $column['height'] }}" rx="{{ min(7, $column['width'] / 3) }}" fill="{{ $column['peak'] ? 'var(--ds-c1)' : 'color-mix(in srgb, var(--ds-c1) 42%, var(--ds-surface))' }}" style="transition-delay: {{ $column['delay'] }}ms"><title>{{ $column['title'] }}</title></rect>
        @if($chart['values'] && $column['value'] > 0)<text class="val" x="{{ $column['centre'] }}" y="{{ $column['y'] - 8 }}" text-anchor="middle">{{ $column['value'] }}</text>@endif
        @if($column['showLabel'])<text x="{{ $column['centre'] }}" y="246" text-anchor="middle">{{ $column['label'] }}</text>@endif
    @endforeach
</svg>
