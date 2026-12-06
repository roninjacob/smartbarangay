@props(['variant' => 'primary', 'size' => null, 'href' => null, 'icon' => null, 'iconOnly' => false, 'loading' => false, 'type' => 'button'])
{{-- Button or link styled as a button (mockup .btn). Variants: primary, secondary, ghost, danger. Sizes: sm, lg.
     An icon-only button needs an aria-label. "loading" disables it and shows a spinner (aria-busy). --}}
@php($variantClass = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'ghost' => 'btn-ghost', 'danger' => 'btn-danger'][$variant] ?? 'btn-primary')
@php($classes = ['btn', $variantClass, 'btn-'.$size => $size, 'btn-icon' => $iconOnly, 'is-loading' => $loading])
@if($href)
    <a {{ $attributes->class($classes) }} href="{{ $href }}">@if($icon)<x-app-icon :name="$icon"/>@endif{{ $slot }}</a>
@else
    <button {{ $attributes->class($classes) }} type="{{ $type }}" @disabled($loading) @if($loading) aria-busy="true" @endif>@if($loading)<span class="ui-spinner" aria-hidden="true"></span>@elseif($icon)<x-app-icon :name="$icon"/>@endif{{ $slot }}</button>
@endif
