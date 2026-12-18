@props(['label', 'caption' => null, 'tableClass' => null])
{{--
    Table wrapper: naka-label na area na puwedeng i-scroll ng keyboard. Ilagay ang <thead>/<tbody> sa slot.
    Nagdadagdag ng classes sa <table> ang "tableClass", halimbawa rv-worklist-table na ginagawang cards ang
    rows sa phone.
--}}
<div {{ $attributes->class(['table-responsive', 'ui-table']) }} tabindex="0" role="region" aria-label="{{ $label }}">
    <table @class(['table dashboard-table align-middle mb-0', $tableClass => $tableClass])>
        @if($caption)<caption class="visually-hidden">{{ $caption }}</caption>@endif
        {{ $slot }}
    </table>
</div>
