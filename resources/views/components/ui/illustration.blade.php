@props(['name' => 'greeting'])
{{-- Decorative inline illustrations drawn from tokens (they follow light and dark). Hidden from assistive tech.
     Names: greeting (home, sea and sun), inbox, calendar, documents. --}}
<svg {{ $attributes->class(['ui-illustration', 'is-'.$name]) }} viewBox="{{ $name === 'greeting' ? '0 0 300 170' : '0 0 120 96' }}" aria-hidden="true" focusable="false">
    @switch($name)
        @case('greeting')
            <circle class="ui-ill-sun sunrise" cx="226" cy="58" r="26"/>
            <path class="ui-ill-hill" d="M0 132c40-22 84-26 132-12s96 14 168-10v60H0Z"/>
            <path class="ui-ill-sea" d="M0 150c22-8 40-8 62 0s40 8 62 0 40-8 62 0 40 8 62 0 34-8 52-2v24H0Z"/>
            <path class="ui-ill-roof" d="M70 92 112 58l42 34"/>
            <rect class="ui-ill-wall" x="80" y="88" width="64" height="44" rx="4"/>
            <path class="ui-ill-check" d="m98 110 9 9 17-19"/>
            @break
        @case('inbox')
            <rect class="ui-ill-wall" x="18" y="22" width="84" height="58" rx="10"/>
            <path class="ui-ill-roof" d="M18 54h24l6 10h24l6-10h24"/>
            <circle class="ui-ill-sun" cx="94" cy="20" r="9"/>
            @break
        @case('calendar')
            <rect class="ui-ill-wall" x="20" y="18" width="80" height="66" rx="10"/>
            <path class="ui-ill-roof" d="M20 38h80M42 12v12M78 12v12"/>
            <path class="ui-ill-check" d="m48 60 8 8 16-17"/>
            @break
        @default
            <rect class="ui-ill-hill" x="34" y="14" width="56" height="70" rx="8"/>
            <rect class="ui-ill-wall" x="24" y="22" width="56" height="70" rx="8"/>
            <path class="ui-ill-roof" d="M36 42h32M36 54h32M36 66h20"/>
            <circle class="ui-ill-sun" cx="84" cy="78" r="12"/>
            <path class="ui-ill-check-dark" d="m79 78 4 4 7-7"/>
    @endswitch
</svg>
