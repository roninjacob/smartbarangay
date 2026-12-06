@props(['chart', 'label'])
{{-- Status donut with its legend (mockup screen 3). The legend repeats every label, count and share in text, so the
     colours are never the only way to read it. The segments sweep in from data-dash (app-shell.js). --}}
<div {{ $attributes->class('chart-donut') }}>
    <svg class="chart" viewBox="0 0 220 220" role="img" aria-label="{{ $label }}: {{ $chart['summary'] }}">
        <g transform="rotate(-90 110 110)">
            @foreach($chart['segments'] as $segment)
                @if($segment['draw'])<circle class="seg" cx="110" cy="110" r="78" fill="none" stroke="{{ $segment['colour'] }}" stroke-width="30" pathLength="100" stroke-dasharray="0 100" data-dash="{{ $segment['dash'] }}" stroke-dashoffset="{{ $segment['offset'] }}" style="transition-delay: {{ $segment['delay'] }}ms"><title>{{ $segment['label'] }}: {{ $segment['count'] }}</title></circle>@endif
            @endforeach
        </g>
        <text x="110" y="106" text-anchor="middle" class="chart-total">{{ number_format($chart['total']) }}</text>
        <text x="110" y="130" text-anchor="middle">{{ $chart['total'] === 1 ? 'request' : 'requests' }}</text>
    </svg>
    <ul class="chart-legend">
        @foreach($chart['segments'] as $segment)
            <li><i style="background: {{ $segment['colour'] }}" aria-hidden="true"></i><span>{{ $segment['label'] }}</span><b>{{ $segment['count'] }} · {{ $segment['percent'] }}%</b></li>
        @endforeach
    </ul>
</div>
