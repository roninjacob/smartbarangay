@props(['label', 'caption' => null])
{{-- Table wrapper: a keyboard-scrollable, labelled region around a dashboard table. Put <thead>/<tbody> in the slot. --}}
<div {{ $attributes->class(['table-responsive', 'ui-table']) }} tabindex="0" role="region" aria-label="{{ $label }}">
    <table class="table dashboard-table align-middle mb-0">
        @if($caption)<caption class="visually-hidden">{{ $caption }}</caption>@endif
        {{ $slot }}
    </table>
</div>
