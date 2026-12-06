@props(['name' => 'greeting'])
{{-- Decorative drawings copied from docs/design/direction-d.html, painted with tokens so they follow light and
     dark. Hidden from assistive tech. greeting: the dashboard banner (sun rises once); inbox: the empty state;
     calendar and documents: the same empty-state sheet with a different mark. --}}
@if($name === 'greeting')
<svg {{ $attributes->class(['ui-illus']) }} viewBox="0 0 300 150" aria-hidden="true" focusable="false">
    <circle class="sunrise" cx="220" cy="62" r="30" style="fill:var(--ds-accent)" opacity=".9"/>
    <path d="M0 112 70 58l40 32 44-46 70 68Z" style="fill:color-mix(in srgb,var(--ds-primary) 55%,var(--ds-surface))"/>
    <path d="M150 112 210 70l90 42Z" style="fill:color-mix(in srgb,var(--ds-primary) 35%,var(--ds-surface))"/>
    <rect x="0" y="108" width="300" height="42" style="fill:color-mix(in srgb,var(--ds-c5) 35%,var(--ds-surface))"/>
    <path d="M0 124c18-8 32-8 50 0s32 8 50 0 32-8 50 0 32 8 50 0 32-8 50 0 32 8 50 0" fill="none" style="stroke:var(--ds-surface)" stroke-width="3" opacity=".8"/>
    <path d="M88 108V84l22-18 22 18v24Z" style="fill:var(--ds-surface)"/><path d="M84 86l26-22 26 22" fill="none" style="stroke:var(--ds-primary)" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
    <rect x="103" y="90" width="14" height="18" rx="2" style="fill:var(--ds-accent)"/>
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
