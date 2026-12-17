@props(['name' => 'greeting'])
{{-- Decorative drawings copied from docs/design/direction-d.html, painted with tokens so they follow light and
     dark. Hidden from assistive tech. Scenes of the Calayo shore for page banners: greeting (a house), requests
     (papers), schedule (a calendar), residents (neighbours), print (a printer at work), messages (a conversation), services
     (certificates), sitios (a map), scanner (a ticket being scanned), device (the IoT scanner), updates (a bell), history (the record).
     Sheets for empty states: inbox, calendar, documents, chat. --}}
@if(in_array($name, ['greeting', 'requests', 'schedule', 'residents', 'print', 'messages', 'services', 'sitios', 'scanner', 'device', 'updates', 'history'], true))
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
    <g class="float is-late"><rect x="120" y="26" width="58" height="76" rx="8" transform="rotate(9 149 64)" style="fill:var(--il-back);stroke:var(--il-line)" stroke-width="2"/></g>
    <g class="float">
        <rect x="84" y="20" width="62" height="82" rx="8" transform="rotate(-5 115 61)" style="fill:var(--il-paper);stroke:var(--il-line)" stroke-width="2"/>
        <g transform="rotate(-5 115 61)" fill="none" stroke-width="4" stroke-linecap="round"><path d="M96 36h22" style="stroke:var(--ds-accent)"/><path d="M96 50h38M96 62h32M96 74h20" style="stroke:var(--il-line)"/></g>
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
    @elseif($name === 'messages')
    {{-- Two people talking: the resident's question, and the office typing its answer. --}}
    <g class="float is-late">
        <path d="M78 24h62a12 12 0 0 1 12 12v20a12 12 0 0 1-12 12H98l-14 12V68h-6a12 12 0 0 1-12-12V36a12 12 0 0 1 12-12Z" style="fill:var(--il-paper);stroke:var(--il-line)" stroke-width="2" stroke-linejoin="round"/>
        <path d="M80 39h22" style="stroke:var(--ds-accent)" stroke-width="4.500" stroke-linecap="round"/><path d="M80 51h54" style="stroke:var(--il-line)" stroke-width="4.500" stroke-linecap="round"/>
    </g>
    <g class="float">
        <path d="M118 62h58a12 12 0 0 1 12 12v16a12 12 0 0 1-12 12h-2v12l-14-12h-42a12 12 0 0 1-12-12V74a12 12 0 0 1 12-12Z" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="2.500" stroke-linejoin="round"/>
        <g class="typing" fill="#FFFFFF"><circle cx="131" cy="82" r="4.500"/><circle cx="147" cy="82" r="4.500"/><circle cx="163" cy="82" r="4.500"/></g>
        <circle cx="186" cy="62" r="8" style="fill:var(--ds-accent);stroke:var(--ds-surface)" stroke-width="2.500"/>
    </g>
    @elseif($name === 'services')
    {{-- The certificates of the barangay: a stack, the top one with its gold seal and a fee coin. --}}
    <g class="float is-late"><rect x="122" y="28" width="58" height="76" rx="8" transform="rotate(10 151 66)" style="fill:var(--il-back);stroke:var(--il-line)" stroke-width="2"/></g>
    <g class="float">
        <rect x="82" y="18" width="72" height="88" rx="9" transform="rotate(-4 118 62)" style="fill:var(--il-paper);stroke:var(--il-line)" stroke-width="2"/>
        <g transform="rotate(-4 118 62)"><path d="M82 27a9 9 0 0 1 9-9h54a9 9 0 0 1 9 9v7H82Z" style="fill:var(--ds-solid)"/><g fill="none" stroke-width="4" stroke-linecap="round" style="stroke:var(--il-line)"><path d="M100 46h36M94 58h48M94 69h30"/></g>
        <path d="m131 92-4 15 8-4 8 4-4-15Z" style="fill:var(--ds-c6)"/><circle cx="135" cy="86" r="11" style="fill:var(--ds-accent)"/><path d="m130 86 3.500 3.500 6.500-7" fill="none" stroke="#FFFFFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></g>
    </g>
    @elseif($name === 'sitios')
    {{-- A map of the barangay with one pin for each sitio. --}}
    <path d="m72 66 34-12 36 12 36-12v48l-36 12-36-12-34 12Z" style="fill:var(--il-paper);stroke:var(--il-line)" stroke-width="2" stroke-linejoin="round"/>
    <path d="M106 54v48M142 66v48" style="stroke:var(--il-line)" stroke-width="2"/><path d="M82 92c14-16 26 6 40-8s24-12 44-14" fill="none" style="stroke:var(--ds-accent)" stroke-width="3" stroke-linecap="round" stroke-dasharray="2 7"/>
    <g class="float is-late"><path d="M90 88s-11-11-11-20a11 11 0 0 1 22 0c0 9-11 20-11 20Z" style="fill:var(--ds-c3)"/><circle cx="90" cy="68" r="4" fill="#FFFFFF"/><path d="M164 78s-11-11-11-20a11 11 0 0 1 22 0c0 9-11 20-11 20Z" style="fill:var(--ds-accent)"/><circle cx="164" cy="58" r="4" fill="#FFFFFF"/></g>
    <g class="float"><path d="M126 86s-15-15-15-28a15 15 0 0 1 30 0c0 13-15 28-15 28Z" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="2"/><circle cx="126" cy="57" r="5.500" fill="#FFFFFF"/></g>
    @elseif($name === 'scanner')
    {{-- The ticket on a phone, with the scan light passing over it. --}}
    <g class="float">
        <rect x="96" y="12" width="64" height="100" rx="12" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="2.500"/><rect x="102" y="22" width="52" height="80" rx="6" style="fill:var(--il-paper)"/>
        <g fill="#14213D"><path d="M109 32h14v14h-14Zm24 0h14v14h-14ZM109 56h14v14h-14Z" /><path d="M132 55h6v6h-6Zm9 9h6v6h-6Zm-9 2h4v4h-4Zm11-11h4v4h-4ZM125 34h4v6h-4Zm2 12h5v5h-5Zm-16 4h6v3h-6Zm32 0h4v3h-4Z"/></g>
        <g style="fill:var(--il-paper)"><path d="M113 36h6v6h-6Zm24 0h6v6h-6Zm-24 24h6v6h-6Z"/></g>
        <path d="M114 82h28M120 91h16" style="stroke:var(--il-line)" stroke-width="4" stroke-linecap="round"/>
        <g class="scan-beam"><path d="M98 34h60" style="stroke:var(--ds-accent)" stroke-width="3.500" stroke-linecap="round"/><path d="M102 36h52v9h-52Z" style="fill:var(--ds-accent)" opacity=".22"/></g>
    </g>
    <path d="M84 24V14h10M172 14h-10M84 98v10h10" fill="none" style="stroke:var(--ds-accent)" stroke-width="3.500" stroke-linecap="round" stroke-linejoin="round" opacity=".8"/>
    @elseif($name === 'device')
    {{-- The scanner: its camera board, the lights and the signal to the office. --}}
    <g fill="none" style="stroke:var(--ds-accent)" stroke-width="4" stroke-linecap="round"><path class="signal" d="M114 35a18 18 0 0 1 26 0"/><path class="signal is-late" d="M106 25a30 30 0 0 1 42 0"/><path class="signal is-later" d="M98 15a42 42 0 0 1 58 0"/></g>
    <path d="M88 58v-5M88 98v5M166 58v-5M166 98v5" style="stroke:var(--ds-accent)" stroke-width="4" stroke-linecap="round"/>
    <rect x="76" y="46" width="102" height="62" rx="11" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="2.500"/>
    <circle cx="116" cy="77" r="22" style="fill:var(--ds-surface)"/><circle cx="116" cy="77" r="15" fill="#14213D"/><circle cx="116" cy="77" r="7" style="fill:var(--ds-c5)"/><circle cx="111" cy="72" r="3" fill="#FFFFFF"/>
    <circle class="printer-light" cx="156" cy="62" r="5" style="fill:var(--ds-c3)"/><circle cx="156" cy="77" r="5" style="fill:var(--ds-accent)"/><path d="M148 93h16" style="stroke:var(--ds-surface)" stroke-width="4" stroke-linecap="round" opacity=".6"/>
    @elseif($name === 'history')
    {{-- The record of the office: entries on one line, and the clock that dates them. --}}
    <g class="float is-late"><rect x="74" y="20" width="88" height="86" rx="10" style="fill:var(--il-paper);stroke:var(--il-line)" stroke-width="2"/><path d="M92 38v50" style="stroke:var(--il-line)" stroke-width="3"/><g fill="none" stroke-width="4" stroke-linecap="round" style="stroke:var(--il-line)"><path d="M104 38h42M104 63h26M104 88h34"/></g><circle cx="92" cy="38" r="6" style="fill:var(--ds-accent)"/><circle cx="92" cy="63" r="6" style="fill:var(--ds-c3)"/><circle cx="92" cy="88" r="6" style="fill:var(--ds-solid)"/></g>
    <g class="float"><circle cx="164" cy="74" r="28" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="3"/><circle cx="164" cy="74" r="20" fill="#FFFFFF"/><path d="M164 74l9 5" stroke="#14213D" stroke-width="4" stroke-linecap="round"/><g class="clock-hand"><circle cx="164" cy="74" r="15" fill="none"/><path d="M164 74V61" style="stroke:var(--ds-c6)" stroke-width="3" stroke-linecap="round"/></g><circle cx="164" cy="74" r="3" fill="#14213D"/></g>
    @elseif($name === 'updates')
    {{-- The office bell, ringing, with the newest note. --}}
    <g class="bell-swing"><path d="M98 88V62a28 28 0 0 1 56 0v26l10 10H88Z" style="fill:var(--ds-accent);stroke:var(--ds-surface)" stroke-width="2.500" stroke-linejoin="round"/><path d="M108 66a18 18 0 0 1 12-17" fill="none" stroke="#FFFFFF" stroke-width="4" stroke-linecap="round" opacity=".6"/><path d="M126 34v-8" style="stroke:var(--ds-accent)" stroke-width="6" stroke-linecap="round"/><path d="M116 102a10 10 0 0 0 20 0Z" style="fill:var(--ds-solid)"/></g>
    <g fill="none" style="stroke:var(--ds-primary)" stroke-width="3.500" stroke-linecap="round"><path class="signal" d="M84 48a44 44 0 0 1 8-14"/><path class="signal is-late" d="M168 48a44 44 0 0 0-8-14"/></g>
    <g class="float"><rect x="148" y="62" width="48" height="32" rx="9" style="fill:var(--il-paper);stroke:var(--il-line)" stroke-width="2"/><path d="M158 73h14M158 83h26" style="stroke:var(--il-line)" stroke-width="4" stroke-linecap="round"/><circle cx="194" cy="64" r="7" style="fill:var(--ds-c6);stroke:var(--ds-surface)" stroke-width="2.500"/></g>
    @else
    <path d="M40 108V90l17-14 17 14v18Z" style="fill:var(--ds-surface)"/><path d="m36 92 21-17 21 17" fill="none" style="stroke:var(--ds-c3)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
    <g class="float is-late"><circle cx="172" cy="68" r="11" style="fill:var(--ds-c3)"/><path d="M152 110c0-16 8-25 20-25s20 9 20 25Z" style="fill:var(--ds-c3)"/><circle cx="104" cy="68" r="11" style="fill:var(--ds-accent)"/><path d="M84 110c0-16 8-25 20-25s20 9 20 25Z" style="fill:var(--ds-accent)"/></g>
    <g class="float" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="3"><circle cx="138" cy="56" r="13"/><path d="M112 112c0-19 10-31 26-31s26 12 26 31Z"/></g>
    @endif
</svg>
@elseif($name === 'chat')
<svg {{ $attributes->class(['ui-illus is-chat']) }} viewBox="0 0 200 130" aria-hidden="true" focusable="false">
    <circle cx="100" cy="64" r="58" style="fill:var(--ds-tint)"/><ellipse cx="100" cy="122" rx="62" ry="5" style="fill:var(--ds-border)"/>
    <g class="float is-late"><path d="M42 20h78a14 14 0 0 1 14 14v22a14 14 0 0 1-14 14H66L48 84V70h-6a14 14 0 0 1-14-14V34a14 14 0 0 1 14-14Z" style="fill:var(--ds-surface);stroke:var(--ds-tint-border)" stroke-width="2" stroke-linejoin="round"/><path d="M46 38h26" style="stroke:var(--ds-accent)" stroke-width="5" stroke-linecap="round"/><path d="M46 52h68" style="stroke:var(--ds-border-strong)" stroke-width="5" stroke-linecap="round"/></g>
    <g class="float"><path d="M98 62h62a14 14 0 0 1 14 14v18a14 14 0 0 1-14 14h-2v12l-16-12H98a14 14 0 0 1-14-14V76a14 14 0 0 1 14-14Z" style="fill:var(--ds-solid);stroke:var(--ds-surface)" stroke-width="3" stroke-linejoin="round"/><g class="typing" fill="#FFFFFF"><circle cx="112" cy="85" r="5"/><circle cx="129" cy="85" r="5"/><circle cx="146" cy="85" r="5"/></g></g>
    <path class="star" d="m166 18 3 8 8 3-8 3-3 8-3-8-8-3 8-3Z" style="fill:var(--ds-accent)"/><path class="star is-late" d="m22 88 2 5 5 2-5 2-2 5-2-5-5-2 5-2Z" style="fill:var(--ds-accent)"/>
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
