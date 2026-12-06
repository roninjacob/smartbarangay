@props(['tone' => 'neutral', 'icon' => null])
{{-- A small pill (mockup .badge) for any other state: tone is ok, warn, danger, info, neutral; always with words. --}}
<span {{ $attributes->class(['ui-badge', 'tone-'.$tone]) }}>@if($icon)<x-app-icon :name="$icon"/>@endif{{ $slot }}</span>
