@props(['title', 'icon' => null, 'illustration' => null, 'headingLevel' => 3])
{{-- Empty list or panel: an icon or a small illustration, a heading, then the slot (text and actions). --}}
<div {{ $attributes->class(['service-empty', 'ui-empty']) }}>
    @if($illustration)<x-ui.illustration :name="$illustration" class="ui-empty-art"/>@elseif($icon)<span class="service-empty-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@endif
    <h{{ $headingLevel }}>{{ $title }}</h{{ $headingLevel }}>
    {{ $slot }}
</div>
