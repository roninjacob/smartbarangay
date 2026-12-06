@php $documents = $kind === 'documents'; @endphp
{{-- Recorded check-ins and finalized PDFs in the Reports layout of docs/design/direction-d.html (screen 3). --}}
<div class="report-page">
    <x-ui.card :title="$documents ? 'Finalized PDFs' : 'Recorded Check-ins'" heading-id="event-scope" :subtitle="($documents ? 'Certificates finalized in this period. A finalized certificate is not proof that it was printed or released.' : 'Residents whose arrival was confirmed by an admin in this period. A QR scan alone is not counted.').' Philippine time.'" class="report-controls" data-reveal>
        <x-slot:actions>@if($report)@include('admin.reports.partials.csv-download', ['exportKind' => $kind])@endif</x-slot:actions>
        <p class="app-note">Appointment reporting is not included. Current schedules can change and are not historical appointment snapshots.</p>
        @if($errors->any())<div class="alert alert-danger" role="alert">Please correct the filters. No report totals are shown.<ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
        @include('admin.reports.partials.filters', ['reportKind' => $kind, 'filterPrefix' => 'event'])
    </x-ui.card>
    @if($reportError)<div class="alert alert-warning" role="alert">{{ $reportError }}</div>@endif
    @if($report)
        <p class="report-period"><strong>{{ $period['start']->format('M j, Y') }} &ndash; {{ $period['end']->format('M j, Y') }}</strong> &middot; Philippine {{ $documents ? 'generation' : 'arrival' }} dates &middot; @include('admin.reports.partials.scope-note')</p>
        <section class="ui-stats is-2" aria-label="Recorded event summary" data-reveal-group>
            <x-ui.stat :label="$title" :value="$report['count']" :icon="$documents ? 'document' : 'check-circle'" note="Valid attributed events within the selected period" data-reveal/>
            <x-ui.stat label="Needs checking" :value="$report['issues']" icon="alert" note="Records with missing or mismatched details; not counted in the totals" data-reveal/>
        </section>
        @if($report['issues'] > 0)<div class="alert alert-warning" role="alert">{{ $report['issues'] }} {{ $documents ? 'legacy or incomplete document' : 'unlinked or malformed arrival' }} {{ $report['issues'] === 1 ? 'record' : 'records' }} within this event period. {{ $report['issues'] === 1 ? 'This record is' : 'These records are' }} excluded from the valid totals, charts and table. No records have been repaired or changed.</div>@endif

        @php
            [$noun, $nounPlural] = $documents ? ['finalized PDF', 'finalized PDFs'] : ['check-in', 'check-ins'];
            $overTime = $charts->columns($report['series'], $report['bucket'], $noun, $nounPlural);
            $byService = $charts->eventServices($report['ranking'], $noun, $nounPlural);
        @endphp
        <section class="report-charts" aria-label="Charts">
            <x-ui.chart-card :title="$overTime['title'] ?? $title.' Over Time'" :subtitle="ucfirst($nounPlural).' per '.$report['bucket'].' · Philippine time'" data-reveal>
                @if($overTime)
                    <x-ui.chart-columns :chart="$overTime" :label="$title.' over time'"/>
                    <details class="report-chart-data"><summary>View exact chart dates and counts</summary><div class="table-responsive"><table class="table table-sm"><caption>Events per {{ $report['bucket'] }} &middot; Philippine time</caption><thead><tr><th scope="col">Date / time</th><th scope="col" class="num">Events</th></tr></thead><tbody>@foreach($report['series'] as $row)<tr><th scope="row">{{ $row['label'] }}</th><td class="num">{{ $row['count'] }}</td></tr>@endforeach</tbody></table></div></details>
                @else
                    <x-ui.empty-state title="No valid recorded events in this period." illustration="calendar"/>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byService['title'] ?? 'Events by Service'" subtitle="Top 5 by event count, plus Other services. Current linked service names." data-reveal>
                @if($byService)
                    <x-ui.chart-bars :chart="$byService" :label="$title.' by service'"/>
                @else
                    <x-ui.empty-state title="No services with valid recorded events."/>
                @endif
            </x-ui.chart-card>
        </section>

        <x-ui.card title="Complete Service Breakdown" subtitle="Includes inactive services and accounts. Names are current labels, not historical snapshots." :padded="false" data-reveal>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Complete service breakdown"><table class="table"><caption class="visually-hidden">Service counts add up to the total above.</caption><thead><tr><th scope="col">Service</th><th scope="col" class="num">Events</th></tr></thead><tbody>@forelse($report['services'] as $row)<tr><th scope="row">{{ $row['name'] }}</th><td class="num">{{ $row['count'] }}</td></tr>@empty<tr><td colspan="2">No matching services.</td></tr>@endforelse</tbody><tfoot><tr><th scope="row">Total</th><td class="num">{{ $report['count'] }}</td></tr></tfoot></table></div>
        </x-ui.card>

        <x-ui.card title="Recorded Event Details" :subtitle="'The CSV download has all valid matching events, across all pages. '.($documents ? 'Older and incomplete document records' : 'Arrivals with missing or mismatched details').' are left out.'" :padded="false" data-reveal>
            @if($report['events']->isEmpty())<p class="report-empty">No matching events on this page. Apply filters to return to page one.</p>@endif
            <div class="table-responsive report-table" tabindex="0" role="region" aria-label="Recorded event details; scroll horizontally on small screens"><table class="table align-middle"><caption class="visually-hidden">Newest event time first &middot; Philippine time &middot; Current linked account and service names</caption><thead><tr><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col">{{ $documents ? 'Finalized at' : 'Checked in at' }}</th><th scope="col">Recorded by</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead><tbody>@foreach($report['events'] as $event)<tr><th scope="row">Request #{{ $event->reservation_id }}</th><td>{{ $event->resident_name }}</td><td>{{ $event->service_name }}</td><td>{{ \Carbon\CarbonImmutable::parse($event->occurred_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td><td>{{ $event->actor_name ?? 'Former account' }}</td><td class="text-end"><a class="btn btn-ghost btn-sm" href="{{ route('admin.reservations.show', $event->reservation_id) }}" aria-label="View Request #{{ $event->reservation_id }}">View details</a></td></tr>@endforeach</tbody></table></div>
            <div class="report-pagination"><span>{{ $report['events']->total() }} matching {{ $report['events']->total() === 1 ? 'event' : 'events' }}</span>{{ $report['events']->links('pagination.civic') }}</div>
        </x-ui.card>
    @endif
</div>
