@props(['title', 'headingId', 'eyebrow', 'icon' => 'document', 'text' => null, 'pill' => null, 'art' => null])
{{-- Page banner: a small gold label, the page's message, one explaining line, an optional pill (date or range),
     an "actions" slot and an optional drawing (a name of x-ui.illustration). The light follows the mouse
     (spotlight.js). The page H1 lives in the topbar, so the title is an H2. --}}
<header {{ $attributes->class(['rp-hero', 'scene-sky', 'has-art' => $art]) }} aria-labelledby="{{ $headingId }}" data-ambient data-reveal>
    <div class="rp-hero-text">
        <p class="rp-eyebrow"><x-app-icon :name="$icon"/>{{ $eyebrow }}</p>
        <h2 class="rp-title" id="{{ $headingId }}">{{ $title }}</h2>
        @if($text)<p class="rp-explain">{{ $text }}</p>@endif
        @if($pill)<p class="rp-range-pill"><x-app-icon name="calendar"/><span>{{ $pill }}</span></p>@endif
        @if($art && isset($actions))<div class="rp-hero-actions">{{ $actions }}</div>@endif
    </div>
    @if($art)
        <x-ui.illustration :name="$art" class="rp-hero-art"/>
        {{-- Phones have no room for the drawing; they keep its sun or moon. --}}
        <x-ui.sky-light class="rp-hero-sky is-phone"/>
    @else
        <x-ui.sky-light class="rp-hero-sky"/>
        @isset($actions)<div class="rp-hero-actions">{{ $actions }}</div>@endisset
    @endif
</header>
