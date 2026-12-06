@props(['name', 'size' => null, 'href' => null, 'label' => null, 'linkText' => 'View'])
@php($extension = strtoupper(pathinfo($name, PATHINFO_EXTENSION) ?: 'FILE'))
{{-- A submitted file (mockup .file): a document icon, the requirement and file name with type and size, and a
     View or Download link. --}}
<div {{ $attributes->class(['rv-file']) }}>
    <span class="rv-file-icon" aria-hidden="true"><x-app-icon name="document"/></span>
    <span class="rv-file-text">
        <b class="rv-file-name">{{ $label ?? $name }}</b>
        <small>@if($label){{ $name }} · @endif{{ $extension }}@if($size !== null) · {{ number_format($size / 1024, 1) }} KB @endif</small>
    </span>
    @if($href)<a class="btn btn-ghost btn-sm rv-file-link" href="{{ $href }}" aria-label="{{ $linkText }} {{ $name }}">{{ $linkText }}</a>@endif
</div>
