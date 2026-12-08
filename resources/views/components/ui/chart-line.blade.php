@props(['chart', 'label'])
{{-- Collections line with a soft area (mockup screen 3). The line draws itself in; points and the peak label fade in. --}}
<svg {{ $attributes->class('chart') }} viewBox="0 0 560 280" role="img" aria-label="{{ $label }}: {{ $chart['summary'] }}">
    <text class="chart-axis" x="58" y="12">{{ $chart['axis']['y'] }}</text>
    <text class="chart-axis" x="299" y="274" text-anchor="middle">{{ $chart['axis']['x'] }}</text>
    <defs><linearGradient id="{{ $chart['gradient'] }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--ds-c3)" stop-opacity=".28"/><stop offset="1" stop-color="var(--ds-c3)" stop-opacity="0"/></linearGradient></defs>
    @foreach($chart['ticks'] as $tick)
        <line class="gl" x1="58" x2="540" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}"/>
        <text x="48" y="{{ $tick['y'] + 4 }}" text-anchor="end">{{ $tick['label'] }}</text>
    @endforeach
    <path class="area" d="{{ $chart['area'] }}" fill="url(#{{ $chart['gradient'] }})"/>
    <path class="line" d="{{ $chart['path'] }}" pathLength="1" fill="none" stroke="var(--ds-c3)" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
    @foreach($chart['points'] as $point)
        <circle class="pt" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="{{ $point['peak'] ? 6 : 4.5 }}" fill="var(--ds-surface)" stroke="var(--ds-c3)" stroke-width="3"><title>{{ $point['title'] }}</title></circle>
        @if($point['showLabel'])<text x="{{ $point['x'] }}" y="246" text-anchor="middle">{{ $point['label'] }}</text>@endif
    @endforeach
    <text class="val" x="{{ $chart['peak']['x'] }}" y="{{ $chart['peak']['y'] }}" text-anchor="{{ $chart['peak']['x'] > 440 ? 'end' : 'middle' }}">{{ $chart['peak']['display'] }}</text>
</svg>
