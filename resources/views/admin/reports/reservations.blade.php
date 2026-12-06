@extends('layouts.authenticated')
@section('dashboard')
{{-- Reports (screen 3 of docs/design/direction-d.html): filters, four charts whose titles state the takeaway,
     then the request table. The charts read the report services' data through ReportChartPresenter. --}}
<div class="report-page">
    <x-ui.card title="Reservation Report" heading-id="report-scope" subtitle="Requests submitted in this period, by status. Times are Philippine time. Status is the request's current status." class="report-controls" data-reveal>
        <x-slot:actions>@if($report)@include('admin.reports.partials.csv-download', ['exportKind' => 'reservations'])@endif</x-slot:actions>
        @if($errors->any())<div class="alert alert-danger" role="alert">Please correct the filters. No report totals are shown.<ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
        @include('admin.reports.partials.filters', ['reportKind' => 'reservations', 'filterPrefix' => 'report'])
    </x-ui.card>
    @if($reportError)<div class="alert alert-warning" role="alert">{{ $reportError }}</div>@endif
    @if($report)
        <p class="report-period"><strong>{{ $period['start']->format('M j, Y') }} – {{ $period['end']->format('M j, Y') }}</strong> · Philippine time · @include('admin.reports.partials.scope-note')</p>
        <section class="ui-stats is-3" aria-label="Submitted request summary" data-reveal-group>
            <x-ui.stat label="Total Requests Submitted" :value="$report['total']" icon="document" note="Submitted within the selected period" data-reveal/>
            <x-ui.stat label="Completed" :value="$report['counts']['completed']" icon="check-circle" note="Current status of these requests" data-reveal/>
            <x-ui.stat label="Still in progress" :value="$report['counts']['pending'] + $report['counts']['under_review'] + $report['counts']['approved'] + $report['counts']['ready_for_pickup']" icon="clock" note="Pending to Ready for Pickup" data-reveal/>
        </section>

        @php
            $overTime = $charts->columns($report['series'], $report['bucket'], 'request', 'requests');
            $byService = $charts->requestServices($report['services']);
            $byStatus = $charts->donut($report['counts'], $report['total']);
        @endphp
        <section class="report-charts" aria-label="Charts">
            <x-ui.chart-card :title="$overTime['title'] ?? 'Requests Submitted Over Time'" :subtitle="'Requests submitted per '.$report['bucket'].' · Philippine time · Missing '.$report['bucket'].'s count as zero.'" data-reveal>
                @if($overTime)
                    <x-ui.chart-columns :chart="$overTime" label="Requests submitted over time"/>
                    <details class="report-chart-data"><summary>View exact chart dates and counts</summary><div class="table-responsive"><table class="table table-sm"><caption>Submissions per {{ $report['bucket'] }} in Philippine time</caption><thead><tr><th scope="col">Date / time</th><th scope="col" class="num">Requests</th></tr></thead><tbody>@foreach($report['series'] as $row)<tr><th scope="row">{{ $row['label'] }}</th><td class="num">{{ $row['count'] }}</td></tr>@endforeach</tbody></table></div></details>
                @else
                    <x-ui.empty-state title="No submissions in this period." illustration="calendar"/>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byService['title'] ?? 'Most Requested Services'" subtitle="Top 5 by submissions. Names reflect the current linked Service records. Ties are ordered by service record." data-reveal>
                @if($byService)
                    <x-ui.chart-bars :chart="$byService" label="Requests by service"/>
                @else
                    <x-ui.empty-state title="No services to rank in this period."/>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byStatus['title'] ?? 'Requests by status'" subtitle="Current status of the requests submitted in this period" data-reveal>
                @if($byStatus)
                    <x-ui.chart-donut :chart="$byStatus" label="Status breakdown"/>
                @else
                    <x-ui.empty-state title="No requests to break down by status."/>
                @endif
            </x-ui.chart-card>
        </section>

        <x-ui.card title="Submitted Requests" heading-id="report-table-title" subtitle="Newest first. The CSV download has all matching submissions, across all pages. Status is current at export time." :padded="false" data-reveal>
            @if($report['reservations']->isEmpty())<p class="report-empty">No requests on this page. Choose another period or return to the first page.</p>@endif
            <div class="table-responsive report-table" tabindex="0" role="region" aria-label="Submitted requests; scroll horizontally on small screens">
                <table class="table align-middle"><caption class="visually-hidden">Newest submissions first. Current status, not historical period-end status.</caption><thead><tr><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col">Submitted (Philippine time)</th><th scope="col">Current status</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead><tbody>
                @foreach($report['reservations'] as $reservation)<tr><th scope="row">Request #{{ $reservation->id }}</th><td>{{ $reservation->user?->name ?? 'Former account' }}</td><td>{{ $reservation->service?->name ?? 'Unavailable service' }}</td><td>{{ $reservation->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td><td><x-ui.status-badge :status="$reservation->status"/></td><td class="text-end"><a class="btn btn-ghost btn-sm" href="{{ route('admin.reservations.show', $reservation) }}" aria-label="View Request #{{ $reservation->id }}">View details</a></td></tr>@endforeach
                </tbody></table>
            </div>
            <div class="report-pagination"><span>{{ $report['reservations']->total() }} matching requests</span>{{ $report['reservations']->links('pagination.civic') }}</div>
        </x-ui.card>
    @endif
</div>
@endsection
