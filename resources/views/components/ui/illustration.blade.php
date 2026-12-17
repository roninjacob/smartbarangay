@props(['name' => 'greeting'])
{{-- Decorative drawings copied from docs/design/direction-d.html, painted with tokens so they follow light and
     dark. Hidden from assistive tech. Scenes of the Calayo shore for page banners: greeting (a house), requests
     (papers), schedule (a calendar), residents (neighbours), print (a printer at work). Sheets for empty states: inbox, calendar, documents. --}}
@if(in_array($name, ['greeting', 'requests', 'schedule', 'residents', 'print'], true))
<svg {{ $attributes->class(['ui-illus']) }} viewBox="0 0 300 150" aria-hidden="true" focusable="false">
    <x-ui.sky-light class="sunrise" x="162" y="4" width="116" height="116"/>
    <path class="sky-night shooting-star" d="M96 14 60 30" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/>
    <path class="cloud" d="M28 38a9 9 0 0 1 9-9 13 13 0 0 1 24-3 10 10 0 0 1 11 12Z" style="fill:var(--ds-cloud)"/>
    <path class="cloud is-late" d="M250 34a7 7 0 0 1 7-7 10 10 0 0 1 18-2 8 8 0 0 1 9 9Z" style="fill:var(--ds-cloud)"/>
    <path d="M0 112 70 58l40 32 44-46 70 68Z" style="fill:color-mix(in srgb,var(--ds-primary) 55%,var(--ds-surface))"/>
    <path d="M150 112 210 70l90 42Z" style="fill:color-mix(in srgb,var(--ds-primary) 35%,var(--ds-surface))"/>
    <rect x="0" y="108" width="300" height="42" style="fill:color-mix(in srgb,var(--ds-c5) 35%,var(--ds-surface))"/>
    <path class="waves" d="M-100 124c18-8 32-8 50 0s32 8 50 0 32-8 50 0 32 8 50 0 32-8 50 0 32 8 50 0 32-8 50 0 32 8 50 0" fill="none" style="stroke:var(--ds-surface)" stroke-width="3" opacity=".8"/>
    <path class="sky-night" d="M204 116h32M210 124h20M214 132h12" stroke="#F8E3A6" stroke-width="2.500" stroke-linecap="round" opacity=".5"/>
    <g class="boat"><path d="M236 122h36l-6 9h-24Z" style="fill:var(--ds-solid)"/><path d="M254 120V96l13 20Z" style="fill:var(--ds-accent)"/><path d="M251 120v-18l-9 15Z" style="fill:var(--ds-surface)"/></g>
    @if($name === 'greeting')
    <path d="M88 108V84l22-18 22 18v24Z" style="fill:var(--ds-surface)"/><path d="M84 86l26-22 26 22" fill="none" style="stroke:var(--ds-primary)" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
    <rect x="103" y="90" width="14" height="18" rx="2" style="fill:var(--ds-accent)"/>
    @elseif($name === 'requests')
    <g class="float is-late"><rect x="120" y="26" width="58" height="76" rx="8" transform="rotate(9 149 64)" style="fill:var(--ds-tint);stroke:var(--ds-border-strong)" stroke-width="2"/></g>
    <g class="float">
        <rect x="84" y="20" width="62" height="82" rx="8" transform="rotate(-5 115 61)" style="fill:var(--ds-surface);stroke:var(--ds-border-strong)" stroke-width="2"/>
        <g transform="rotate(-5 115 61)" fill="none" stroke-width="4" stroke-linecap="round"><path d="M96 36h22" style="stroke:var(--ds-accent)"/><path d="M96 50h38M96 62h32M96 74h20" style="stroke:var(--ds-border-strong)"/></g>
        <circle cx="140" cy="90" r="14" style="fill:var(--ds-c3)"/><path d="m133.5 90 4.5 4.5 8.5-9" fill="none" style="stroke:var(--ds-surface)" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
    </g>
    @elseif($name === 'schedule')
    <g class="float">
        <rect x="82" y="26" width="92" height="80" rx="11" style="fill:var(--ds-surface);stroke:var(--ds-border-strong)" stroke-width="2"/>
        <path d="M82 37a11 11 0 0 1 11-11h70a11 11 0 0 1 11 11v10H82Z" style="fill:var(--ds-solid)"/>
        <path d="M104 20v12M152 20v12" style="stroke:var(--ds-accent)" stroke-width="5" stroke-linecap="round"/>
        <path d="M99 62h.1M118 62h.1M156 62h.1M99 80h.1M137 80h.1M156 80h.1" style="stroke:var(--ds-tint-border)" stroke-width="12" stroke-linecap="round"/>
        <path d="M137 62h.1" style="stroke:var(--ds-c3)" stroke-width="12" stroke-linecap="round"/><path d="M118 80h.1" style="stroke:var(--ds-accent)" stroke-width="12" stroke-linecap="round"/>
    </g>
    @elseif($name === 'print')
    <g>
        <rect x="98" y="18" width="64" height="42" rx="6" style="fill:var(--ds-tint);stroke:var(--ds-border-strong)" stroke-width="2"/>
        <rect x="80" y="48" width="100" height="40" rx="11" style="fill:var(--ds-solid)"/>
        <path d="M80 59a11 11 0 0 1 11-11h78a11 11 0 0 1 11 11v5H80Z" style="fill:color-mix(in srgb,var(--ds-solid) 72%,#FFFFFF)"/>
        <circle class="printer-light" cx="168" cy="57" r="3.500" style="fill:var(--ds-accent)"/>
        <rect x="92" y="74" width="76" height="6" rx="3" style="fill:color-mix(in srgb,var(--ds-solid) 45%,#0B1322)"/>
        <svg x="92" y="77" width="76" height="58" viewBox="0 0 76 58"><g class="printer-sheet"><rect x="8" y="-6" width="60" height="58" rx="5" style="fill:var(--ds-surface);stroke:var(--ds-border-strong)" stroke-width="2"/><g fill="none" stroke-width="4" stroke-linecap="round"><path d="M27 10h22" style="stroke:var(--ds-accent)"/><path d="M18 21h40M18 31h34" style="stroke:var(--ds-border-strong)"/></g><circle cx="54" cy="41" r="6" style="fill:var(--ds-c3)"/></g></svg>
    </g>
    @else
    <path d="M40 108V90l17-14 17 14v18Z" style="fill:var(--ds-surface)"/><path d="m36 92 21-17 21 17" fill="none" style="stroke:var(--ds-c3)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
    <g class="float is-late"><circle cx="172" cy="68" r="11" style="fill:var(--ds-c3)"/><path d="M152 110c0-16 8-25 20-25s20 9 20 25Z" style="fill:var(--ds-c3)"/><circle cx="104" cy="68" r="11" style="fill:var(--ds-accent)"/><path d="M84 110c0-16 8-25 20-25s20 9 20 25Z" style="fill:var(--ds-accent)"/></g>
    <g class="float" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="3"><circle cx="138" cy="56" r="13"/><path d="M112 112c0-19 10-31 26-31s26 12 26 31Z"/></g>
    @endif
</svg>
@else
<svg {{ $attributes->class(['ui-illus']) }} width="120" height="96" viewBox="0 0 120 96" aria-hidden="true" focusable="false">
    <ellipse cx="60" cy="86" rx="44" ry="6" style="fill:var(--ds-border)"/>
    <rect x="30" y="14" width="60" height="70" rx="10" style="fill:var(--ds-surface);stroke:var(--ds-border)" stroke-width="2"/>
    @if($name === 'calendar')
        <path d="M30 32h60M46 8v12M74 8v12" style="stroke:var(--ds-border)" stroke-width="5" stroke-linecap="round"/>
        <path d="M42 48h10M58 48h10M42 62h10" style="stroke:var(--ds-border)" stroke-width="5" stroke-linecap="round"/>
    @else
        <path d="M42 34h36M42 46h28M42 58h20" style="stroke:var(--ds-border)" stroke-width="5" stroke-linecap="round"/>
    @endif
    <circle cx="84" cy="62" r="17" style="fill:var(--ds-tint)"/><path d="m76.5 62 5 5 9.5-10" fill="none" style="stroke:var(--ds-primary)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
@endif
