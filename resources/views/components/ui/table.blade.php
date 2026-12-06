@props(['label', 'caption' => null, 'tableClass' => null])
{{-- Table wrapper: a keyboard-scrollable, labelled region around a dashboard table. Put <thead>/<tbody> in the slot.
     "tableClass" adds classes to the <table>, for example rv-worklist-table, which turns rows into cards on phones. --}}
<div {{ $attributes->class(['table-responsive', 'ui-table']) }} tabindex="0" role="region" aria-label="{{ $label }}">
    <table @class(['table dashboard-table align-middle mb-0', $tableClass => $tableClass])>
        @if($caption)<caption class="visually-hidden">{{ $caption }}</caption>@endif
        {{ $slot }}
    </table>
</div>
