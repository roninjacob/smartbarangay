@props(['title', 'id' => null, 'subtitle' => null, 'headingLevel' => 2])
{{-- Page section: heading, optional subtitle and actions, then content. Labelled by its heading. --}}
@php($headingId = ($id ?? \Illuminate\Support\Str::slug($title)).'-heading')
<section {{ $attributes->class(['ui-section'])->merge(['id' => $id, 'aria-labelledby' => $headingId]) }}>
    <header class="ui-section-head">
        <div class="min-w-0">
            <h{{ $headingLevel }} id="{{ $headingId }}" class="ui-section-title">{{ $title }}</h{{ $headingLevel }}>
            @if($subtitle)<p class="ui-section-sub">{{ $subtitle }}</p>@endif
        </div>
        @isset($actions)<div class="ui-section-actions">{{ $actions }}</div>@endisset
    </header>
    {{ $slot }}
</section>
