@props(['title', 'icon' => null, 'illustration' => 'inbox', 'headingLevel' => 3])
{{-- Empty na listahan o panel: maliit na drawing, heading, tapos ang slot (text at actions). --}}
<div {{ $attributes->class(['ui-empty']) }}>
    @if($icon)<span class="ui-empty-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@else<x-ui.illustration :name="$illustration" class="ui-empty-art"/>@endif
    <h{{ $headingLevel }} class="ui-empty-title">{{ $title }}</h{{ $headingLevel }}>
    {{ $slot }}
</div>
