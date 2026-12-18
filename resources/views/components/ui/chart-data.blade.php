@props(['table', 'summary' => 'View data', 'caption' => null])
{{--
    "View data" sa ilalim ng chart: parehong figures bilang accessible na table, sarado by default at bukas
    kapag pini-print.
--}}
<details {{ $attributes->class('report-chart-data') }}>
    <summary><x-app-icon name="list"/>{{ $summary }}</summary>
    <div class="table-responsive">
        <table class="table table-sm">
            @if($caption)<caption>{{ $caption }}</caption>@endif
            <thead><tr>@foreach($table['headers'] as $header)<th scope="col" @class(['num' => ! $loop->first])>{{ $header }}</th>@endforeach</tr></thead>
            <tbody>@foreach($table['rows'] as $row)<tr>@foreach($row as $cell)@if($loop->first)<th scope="row">{{ $cell }}</th>@else<td class="num">{{ $cell }}</td>@endif @endforeach</tr>@endforeach</tbody>
        </table>
    </div>
</details>
