{{--
    Ilaw sa langit ng Calayo: araw kapag umaga, buwan at bituin kapag gabi. Parehong iginuguhit at isa lang
    ang ipinapakita ng page (html[data-daypart], App\Support\DayPart). Gamit mag-isa sa sign-in pages at sa
    loob ng banner drawings.
--}}
<svg {{ $attributes->class(['ui-sky']) }} viewBox="0 0 160 160" fill="none" aria-hidden="true" focusable="false">
    <g class="sky-day">
        <circle cx="80" cy="80" r="66" style="fill:var(--ds-accent)" opacity=".14"/>
        <path class="sun-rays" d="M80 22V10M121 39l8.500-8.500M138 80h12M121 121l8.500 8.500M80 138v12M39 121l-8.500 8.500M22 80H10M39 39l-8.500-8.500" style="stroke:var(--ds-accent)" stroke-width="6" stroke-linecap="round" opacity=".75"/>
        <circle cx="80" cy="80" r="44" style="fill:var(--ds-accent)"/>
        <circle cx="68" cy="66" r="24" fill="#FFF3C9" opacity=".45"/>
    </g>
    <g class="sky-night">
        <circle class="moon-glow" cx="78" cy="80" r="62" fill="#F8E7B4" opacity=".12"/>
        <path d="M88 39.500A42 42 0 1 0 119.500 89 34 34 0 0 1 88 39.500Z" fill="#F8E3A6"/>
        <path d="M62 62a5 5 0 1 0 .1 0M55 88a7 7 0 1 0 .1 0M82 104a4 4 0 1 0 .1 0" fill="#E3C474" opacity=".55"/>
        <path class="star" d="m122 36 2.500 6.500 6.500 2.500-6.500 2.500-2.500 6.500-2.500-6.500-6.500-2.500 6.500-2.500Z" fill="#FFF3CF"/>
        <path class="star is-late" d="m144 74 1.800 4.700 4.700 1.800-4.700 1.800-1.800 4.700-1.800-4.700-4.700-1.800 4.700-1.800Z" fill="#FFFFFF"/>
        <path class="star is-later" d="m24 24 1.600 4.200 4.200 1.600-4.200 1.600-1.600 4.200-1.600-4.200-4.200-1.600 4.200-1.600Z" fill="#FFFFFF"/>
    </g>
</svg>
