@props(['tone' => 'neutral', 'icon' => null])
{{-- Maliit na pill para sa ibang state: ok, warn, danger, info o neutral ang tone; laging may salita. --}}
<span {{ $attributes->class(['ui-badge', 'tone-'.$tone]) }}>@if($icon)<x-app-icon :name="$icon"/>@endif{{ $slot }}</span>
