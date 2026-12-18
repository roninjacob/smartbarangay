@props(['title', 'headingId', 'eyebrow', 'icon' => 'document', 'text' => null, 'pill' => null, 'art' => null])
{{--
    Page banner: maliit na gold label, message ng page, isang linyang paliwanag, optional na pill (petsa o
    range), "actions" slot at optional na drawing (pangalan ng x-ui.illustration). Sumusunod sa mouse ang ilaw
    (spotlight.js). Nasa topbar ang H1, kaya H2 ang title.
--}}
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
        {{-- Walang lugar sa phone para sa drawing; araw o buwan lang ang naiiwan. --}}
        <x-ui.sky-light class="rp-hero-sky is-phone"/>
    @else
        <x-ui.sky-light class="rp-hero-sky"/>
        @isset($actions)<div class="rp-hero-actions">{{ $actions }}</div>@endisset
    @endif
</header>
