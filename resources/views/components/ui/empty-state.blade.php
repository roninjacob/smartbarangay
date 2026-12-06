@props(['title', 'icon' => null, 'illustration' => 'inbox', 'headingLevel' => 3])
{{-- Empty list or panel (mockup .empty): a small drawing, a heading, then the slot (text and actions). --}}
<div {{ $attributes->class(['ui-empty']) }}>
    @if($icon)<span class="ui-empty-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@else<x-ui.illustration :name="$illustration" class="ui-empty-art"/>@endif
    <h{{ $headingLevel }} class="ui-empty-title">{{ $title }}</h{{ $headingLevel }}>
    {{ $slot }}
</div>
