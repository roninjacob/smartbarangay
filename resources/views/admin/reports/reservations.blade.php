@extends('layouts.authenticated')
@section('dashboard')
{{-- Reservation Report in the shared Reports layout (06F, mockup screen 3): header, filter bar, KPIs, charts whose
     titles state the takeaway (each with View data), the request table. Data: ReportPagePresenter ($page) and
     ReportChartPresenter ($charts) over ReservationReports. --}}
<div class="report-page" data-report="reservations">
    @include('admin.reports.partials.header')
    @include('admin.reports.partials.filter-bar', ['reportKind' => 'reservations'])
    @if($reportError)<div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><p class="m-0">{{ $reportError }}</p></div>@endif
    @if($report)
        @include('admin.reports.partials.kpis')

        <section class="report-charts" aria-label="Charts">
            <x-ui.chart-card :title="$overTime['title'] ?? 'Requests over time'" :subtitle="'Requests submitted per '.$report['bucket'].'. Missing '.$report['bucket'].'s count as zero.'" data-reveal>
                @if($overTime)
                    <x-ui.chart-columns :chart="$overTime" label="Requests submitted over time"/>
                    <x-ui.chart-data :table="$overTime['table']" summary="View exact chart dates and counts" :caption="'Requests per '.$report['bucket'].', Philippine time'"/>
                @else
                    <x-ui.empty-state title="No submissions in this period." illustration="calendar"><p>Choose another period above.</p></x-ui.empty-state>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byService['title'] ?? 'Requests by service'" subtitle="Top 5 services by requests submitted." data-reveal>
                @if($byService)
                    <x-ui.chart-bars :chart="$byService" label="Requests by service"/>
                    <x-ui.chart-data :table="$byService['table']" caption="Top 5 services"/>
                @else
                    <x-ui.empty-state title="No services to rank in this period."/>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byStatus['title'] ?? 'Requests by status'" subtitle="Where these requests stand today." data-reveal>
                @if($byStatus)
                    <x-ui.chart-donut :chart="$byStatus" label="Status breakdown"/>
                    <x-ui.chart-data :table="$byStatus['table']" caption="Current status of the requests in this period"/>
                @else
                    <x-ui.empty-state title="No requests to break down by status."/>
                @endif
            </x-ui.chart-card>
            <a class="ui-card rp-crosslink u-lift" href="{{ route('admin.reports.collections', array_intersect_key($filters, array_flip(['period', 'date', 'start', 'end']))) }}" data-reveal>
                <span class="rp-crosslink-icon" aria-hidden="true"><x-app-icon name="cash"/></span>
                <span><b>Fees collected in this period</b><small>Payments, totals and fees by service are in the Collections report.</small></span>
                <span class="rp-crosslink-go">Open Collections<x-app-icon name="arrow"/></span>
            </a>
        </section>

        <x-ui.card icon="clock" title="What happened in this period" heading-id="report-events-title" subtitle="Counted on the day it happened, Philippine time, even when the request was submitted earlier." data-reveal>
            <ul class="rp-events" data-reveal-group>
                @foreach($page->events() as $event)
                    <li @class(['ui-tile', 'rp-event', 'tone-'.$event['tone'], 'is-none' => $event['count'] === 0]) data-event="{{ $event['key'] }}" data-reveal>
                        <span class="rp-event-icon" aria-hidden="true"><x-app-icon :name="$event['icon']"/></span>
                        <span class="min-w-0"><b>{{ number_format($event['count']) }}</b><strong>{{ $event['label'] }}</strong><small>{{ $event['note'] }}</small></span>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>

        <x-ui.card icon="document" title="Submitted requests" heading-id="report-table-title" subtitle="Newest first. Download CSV has every matching request, not just this page. Status is the current status." :padded="false" class="rp-table-card" data-reveal>
            @if($report['reservations']->isEmpty())
                <x-ui.empty-state title="No requests to list." illustration="inbox"><p>No requests were submitted in {{ $page->range() }}.</p></x-ui.empty-state>
            @else
                <div class="table-responsive report-table" tabindex="0" role="region" aria-label="Submitted requests; scroll sideways on small screens">
                    <table class="table align-middle"><caption class="visually-hidden">Newest submissions first. Current status, not the status at the end of the period.</caption><thead><tr><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col" class="rp-noprint"><span class="visually-hidden">Action</span></th></tr></thead><tbody>
                    @foreach($report['reservations'] as $reservation)<tr><th scope="row">Request #{{ $reservation->id }}</th><td>{{ $reservation->submitted_name }}</td><td>{{ $reservation->service?->name ?? 'Unavailable service' }}</td><td>{{ $reservation->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td><td><x-ui.status-badge :status="$reservation->status"/>@if($reservation->closed_without_release)<small class="d-block text-secondary">Closed without release</small>@endif</td><td class="text-end rp-noprint"><a class="btn btn-ghost btn-sm" href="{{ route('admin.reservations.show', $reservation) }}" aria-label="View Request #{{ $reservation->id }}">View details</a></td></tr>@endforeach
                    </tbody></table>
                </div>
            @endif
            <div class="report-pagination"><span>{{ number_format($report['reservations']->total()) }} matching {{ $report['reservations']->total() === 1 ? 'request' : 'requests' }}</span>{{ $report['reservations']->links('pagination.civic') }}</div>
        </x-ui.card>
    @endif
</div>
@endsection
