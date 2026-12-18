@props(['chart', 'label'])
{{-- Keep the peso scale and exact amounts from the presenter. One column per period. --}}
@php
    $slot = 456 / count($chart['points']);
    $width = min(58, $slot * .68);
@endphp
<svg {{ $attributes->class('chart') }} viewBox="0 0 560 280" role="img" aria-label="{{ $label }}: {{ $chart['summary'] }}">
    <text class="chart-axis" x="84" y="12">{{ $chart['axis']['y'] }}</text>
    <text class="val" x="540" y="12" text-anchor="end">Peak {{ $chart['peak']['display'] }}</text>
    <text class="chart-axis" x="312" y="274" text-anchor="middle">{{ $chart['axis']['x'] }}</text>
    <defs>
        <linearGradient id="{{ $chart['gradient'] }}" x1="0" y1="0" x2="0" y2="1">
            <stop stop-color="var(--ds-c3)"/>
            <stop offset="1" stop-color="var(--ds-c1)"/>
        </linearGradient>
    </defs>
    @foreach($chart['ticks'] as $tick)
        <line class="gl" x1="84" x2="540" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" stroke-dasharray="4 4"/>
        <text x="76" y="{{ $tick['y'] + 4 }}" text-anchor="end">{{ $tick['label'] }}</text>
    @endforeach
    @foreach($chart['points'] as $point)
        @php($centre = 84 + ($loop->index + .5) * $slot)
        <g class="rp-period">
            <title>{{ $point['title'] }}</title>
            <rect x="{{ $centre - $slot / 2 }}" y="26" width="{{ $slot }}" height="200" fill="transparent"/>
            @if($point['y'] < 226)
                <rect class="bar" x="{{ $centre - $width / 2 }}" y="{{ $point['y'] }}" width="{{ $width }}" height="{{ 226 - $point['y'] }}" rx="{{ min(7, $width / 3) }}" fill="url(#{{ $chart['gradient'] }})" opacity="{{ $point['peak'] ? 1 : .72 }}"/>
            @else
                <line x1="{{ $centre - $width / 2 }}" x2="{{ $centre + $width / 2 }}" y1="226" y2="226" stroke="var(--ds-border-strong)" stroke-width="2"/>
            @endif
            @if($point['showLabel'])<text x="{{ $centre }}" y="246" text-anchor="middle">{{ $point['label'] }}</text>@endif
        </g>
    @endforeach
</svg>
