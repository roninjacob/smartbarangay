{{-- Recorded Check-ins and Finalized PDFs in the shared Reports layout (06F, mockup screen 3): header, filter
     bar, KPIs, the over-time columns and by-service bars (each with View data), the service breakdown and the
     event table. Data: ReportPagePresenter ($page) and ReportChartPresenter charts over RecordedEventReports. --}}
<div class="report-page" data-report="{{ $kind }}">
    @include('admin.reports.partials.header')
    @include('admin.reports.partials.filter-bar', ['reportKind' => $kind])
    @if($reportError)<div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><p class="m-0">{{ $reportError }}</p></div>@endif
    @if($report)
        @include('admin.reports.partials.kpis')
        @if($report['issues'] > 0)
            <div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><p class="m-0">{{ $report['issues'] }} {{ $kind === 'documents' ? 'legacy or incomplete document' : 'unlinked or malformed arrival' }} {{ $report['issues'] === 1 ? 'record' : 'records' }} within this event period. {{ $report['issues'] === 1 ? 'This record is' : 'These records are' }} left out of the totals, charts and table. No records have been repaired or changed.</p></div>
        @endif

        <section class="report-charts" aria-label="Charts">
            <x-ui.chart-card :title="$overTime['title'] ?? $title.' over time'" :subtitle="($kind === 'documents' ? 'Certificates finalized' : 'Check-ins recorded').' per '.$report['bucket'].'. Missing '.$report['bucket'].'s count as zero.'" data-reveal>
                @if($overTime)
                    <x-ui.chart-columns :chart="$overTime" :label="$title.' over time'"/>
                    <x-ui.chart-data :table="$overTime['table']" summary="View exact chart dates and counts" :caption="($kind === 'documents' ? 'Certificates finalized' : 'Check-ins recorded').' per '.$report['bucket'].', Philippine time'"/>
                @else
                    <x-ui.empty-state title="No valid recorded events in this period." illustration="calendar"><p>Choose another period above.</p></x-ui.empty-state>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byService['title'] ?? $title.' by service'" subtitle="Top 5 services, plus Other services." data-reveal>
                @if($byService)
                    <x-ui.chart-bars :chart="$byService" :label="$title.' by service'"/>
                    <x-ui.chart-data :table="$byService['table']" :caption="$title.' by service'"/>
                @else
                    <x-ui.empty-state title="No services with valid recorded events."/>
                @endif
            </x-ui.chart-card>
        </section>

        <x-ui.card icon="services" title="Complete Service Breakdown" subtitle="Includes inactive services and accounts. Names are the current service names." :padded="false" data-reveal>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Complete service breakdown"><table class="table"><caption class="visually-hidden">Service counts add up to the total above.</caption><thead><tr><th scope="col">Service</th><th scope="col" class="num">{{ $kind === 'documents' ? 'Certificates' : 'Check-ins' }}</th></tr></thead><tbody>@forelse($report['services'] as $row)<tr><th scope="row">{{ $row['name'] }}</th><td class="num">{{ number_format($row['count']) }}</td></tr>@empty<tr><td colspan="2">No services in this period.</td></tr>@endforelse</tbody><tfoot><tr><th scope="row">Total</th><td class="num">{{ number_format($report['count']) }}</td></tr></tfoot></table></div>
        </x-ui.card>

        <x-ui.card icon="check-circle" :title="$kind === 'documents' ? 'Finalized certificates' : 'Recorded check-ins'" :subtitle="'Newest first. Download CSV has every matching record, not just this page. '.($kind === 'documents' ? 'Older and incomplete document records' : 'Arrivals with missing or mismatched details').' are left out.'" :padded="false" class="rp-table-card" data-reveal>
            @if($report['events']->isEmpty())
                <x-ui.empty-state :title="$kind === 'documents' ? 'No certificates to list.' : 'No check-ins to list.'" illustration="inbox"><p>Nothing was recorded in {{ $page->range() }}.</p></x-ui.empty-state>
            @else
                <div class="table-responsive report-table" tabindex="0" role="region" aria-label="Recorded event details; scroll sideways on small screens"><table class="table align-middle"><caption class="visually-hidden">Newest event time first, Philippine time, resident names as submitted, current service names</caption><thead><tr><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col">{{ $kind === 'documents' ? 'Finalized at' : 'Checked in at' }}</th><th scope="col">Recorded by</th><th scope="col" class="rp-noprint"><span class="visually-hidden">Action</span></th></tr></thead><tbody>@foreach($report['events'] as $event)<tr><th scope="row">Request #{{ $event->reservation_id }}</th><td>{{ $event->resident_name }}</td><td>{{ $event->service_name }}@if($event->voided_at ?? null) <x-ui.badge tone="danger" icon="ban">Void</x-ui.badge>@endif</td><td>{{ \Carbon\CarbonImmutable::parse($event->occurred_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td><td>{{ $event->actor_name ?? 'Former account' }}</td><td class="text-end rp-noprint"><a class="btn btn-ghost btn-sm" href="{{ route('admin.reservations.show', $event->reservation_id) }}" aria-label="View Request #{{ $event->reservation_id }}">View details</a></td></tr>@endforeach</tbody></table></div>
            @endif
            <div class="report-pagination"><span>{{ number_format($report['events']->total()) }} matching {{ $report['events']->total() === 1 ? 'record' : 'records' }}</span>{{ $report['events']->links('pagination.civic') }}</div>
        </x-ui.card>
        <p class="app-note rp-footnote">Appointment reporting is not included. Current schedules can change and are not historical appointment snapshots.</p>
    @endif
</div>
