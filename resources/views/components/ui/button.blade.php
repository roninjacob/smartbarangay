@props(['variant' => 'primary', 'size' => null, 'href' => null, 'icon' => null, 'iconOnly' => false, 'loading' => false, 'type' => 'button'])
{{--
    Button o link na mukhang button. Variants: primary, secondary, ghost, danger. Sizes: sm, lg. Kailangan ng
    aria-label ang icon-only na button. Dine-disable ng "loading" at may spinner (aria-busy).
--}}
@php($variantClass = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'ghost' => 'btn-ghost', 'danger' => 'btn-danger'][$variant] ?? 'btn-primary')
@php($classes = ['btn', $variantClass, 'btn-'.$size => $size, 'btn-icon' => $iconOnly, 'is-loading' => $loading])
@if($href)
    <a {{ $attributes->class($classes) }} href="{{ $href }}">@if($icon)<x-app-icon :name="$icon"/>@endif{{ $slot }}</a>
@else
    <button {{ $attributes->class($classes) }} type="{{ $type }}" @disabled($loading) @if($loading) aria-busy="true" @endif>@if($loading)<span class="ui-spinner" aria-hidden="true"></span>@elseif($icon)<x-app-icon :name="$icon"/>@endif{{ $slot }}</button>
@endif
