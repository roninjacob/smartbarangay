@extends('layouts.authenticated')
@section('dashboard')
{{-- Collections report in the Reports layout of docs/design/direction-d.html (screen 3): filters, totals, the
     collections line and the by-service bars, then the service breakdown and the payment table. --}}
<div class="report-page">
    <x-ui.card title="Collections" heading-id="collection-scope" subtitle="Payments recorded at the barangay hall in this period. Based on payment time, Philippine time. Payments that need checking are not added to the totals." class="report-controls" data-reveal>
        <x-slot:actions>@if($report)@include('admin.reports.partials.csv-download', ['exportKind' => 'collections'])@endif</x-slot:actions>
        @if($errors->any())<div class="alert alert-danger" role="alert">Please correct the filters. No collection totals are shown.<ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
        @include('admin.reports.partials.filters', ['reportKind' => 'collections', 'filterPrefix' => 'collection'])
    </x-ui.card>
    @if($reportError)<div class="alert alert-warning" role="alert">{{ $reportError }}</div>@endif
    @if($report)
        <p class="report-period"><strong>{{ $period['start']->format('M j, Y') }} – {{ $period['end']->format('M j, Y') }}</strong> · Philippine payment dates · @include('admin.reports.partials.scope-note')</p>
        <section class="ui-stats is-2" aria-label="Valid collection summary" data-reveal-group>
            <x-ui.stat label="Valid Recorded Collections" :value="$report['amount']" :formatted="\App\Support\ServiceFee::format($report['amount'])" prefix="₱" :decimals="2" icon="cash" note="Actual recorded payment amounts" data-reveal/>
            <x-ui.stat label="Valid Paid Transactions" :value="$report['count']" icon="check-circle" note="Valid payments within the selected period" data-reveal/>
        </section>
        @if($report['integrity_count'] > 0)<div class="alert alert-danger" role="alert">{{ $report['integrity_count'] }} {{ $report['integrity_count'] === 1 ? 'payment needs' : 'payments need' }} checking in this period: the recorded amount does not match the request's fee. They are left out of all totals and charts. Select Needs checking below to review them.</div>@endif

        @php
            $overTime = $charts->line($report['series'], $report['bucket'], $report['amount'], $report['count']);
            $byService = $charts->collectionServices($report['ranking']);
        @endphp
        <section class="report-charts" aria-label="Charts">
            <x-ui.chart-card :title="$overTime['title'] ?? 'Collections Over Time'" :subtitle="'Valid fees collected per '.$report['bucket'].' · Philippine time'" data-reveal>
                @if($overTime)
                    <x-ui.chart-line :chart="$overTime" label="Valid collections over time"/>
                    <details class="report-chart-data"><summary>View exact chart dates and amounts</summary><div class="table-responsive"><table class="table table-sm"><caption>Valid payments per {{ $report['bucket'] }} · Philippine time</caption><thead><tr><th scope="col">Date / time</th><th scope="col" class="num">Amount (PHP)</th><th scope="col" class="num">Payments</th></tr></thead><tbody>@foreach($report['series'] as $row)<tr><th scope="row">{{ $row['label'] }}</th><td class="num">{{ \App\Support\ServiceFee::format($row['amount']) }}</td><td class="num">{{ $row['count'] }}</td></tr>@endforeach</tbody></table></div></details>
                @else
                    <x-ui.empty-state title="No valid recorded collections in this period." illustration="calendar"/>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byService['title'] ?? 'Collections by Service'" subtitle="Top 5 by collected amount, plus Other services. Current linked service names." data-reveal>
                @if($byService)
                    <x-ui.chart-bars :chart="$byService" label="Collections by service"/>
                @else
                    <x-ui.empty-state title="No services with valid collections."/>
                @endif
            </x-ui.chart-card>
        </section>

        <x-ui.card title="Complete Service Breakdown" subtitle="All services represented in the valid collections above, including inactive services. Names are not historical snapshots." :padded="false" data-reveal>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Complete collection service breakdown"><table class="table"><caption class="visually-hidden">Service totals add up to the valid collections.</caption><thead><tr><th scope="col">Service</th><th scope="col" class="num">Payments</th><th scope="col" class="num">Collected amount</th></tr></thead><tbody>@forelse($report['services'] as $row)<tr><th scope="row">{{ $row['name'] }}</th><td class="num">{{ $row['count'] }}</td><td class="num">{{ \App\Support\ServiceFee::format($row['amount']) }}</td></tr>@empty<tr><td colspan="3">No matching service collections.</td></tr>@endforelse</tbody><tfoot><tr><th scope="row">Total</th><td class="num">{{ $report['count'] }}</td><td class="num">{{ \App\Support\ServiceFee::format($report['amount']) }}</td></tr></tfoot></table></div>
        </x-ui.card>

        <x-ui.card :title="$filters['view'] === 'integrity' ? 'Needs checking' : 'Valid Payments'" heading-id="collection-table-heading" :subtitle="'The CSV download has all matching '.($filters['view'] === 'integrity' ? 'payments that need checking, which are left out of the totals' : 'valid payments; payments that need checking are left out').', across all pages.'" :padded="false" data-reveal>
            <div class="report-table-tools">
                <nav class="rv-chips" aria-label="Payment table view">@foreach(['valid' => 'Valid Payments', 'integrity' => 'Needs checking'] as $value => $label)<a class="rv-chip" href="{{ route('admin.reports.collections', [...$filters, 'view' => $value]) }}" @if($filters['view'] === $value) aria-current="page" @endif>{{ $label }} <span class="rv-status-tab-count">{{ $value === 'valid' ? $report['count'] : $report['integrity_count'] }}</span></a>@endforeach</nav>
                <p class="app-note mb-0">{{ $filters['view'] === 'integrity' ? 'These recorded amounts are not included in collections. This report cannot correct or overwrite payments.' : 'Valid payments only. Cards and charts retain this same population when you switch table views.' }}</p>
            </div>
            @if($report['payments']->isEmpty())<p class="report-empty">No matching payment records on this page. Apply filters to return to page one.</p>@endif
            <div class="table-responsive collection-table" tabindex="0" role="region" aria-label="Recorded payments; scroll horizontally on small screens"><table class="table align-middle"><caption class="visually-hidden">Newest payment time first · Philippine time</caption><thead><tr><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col" class="num">Recorded amount</th><th scope="col">Paid at</th><th scope="col">Recorded by</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead><tbody>
            @foreach($report['payments'] as $payment)<tr><th scope="row">Request #{{ $payment->reservation_id }}</th><td>{{ $payment->reservation?->user?->name ?? 'Former account' }}</td><td>{{ $payment->reservation?->service?->name ?? 'Unavailable service' }}</td><td class="num">{{ \App\Support\ServiceFee::format($payment->amount) }}</td><td>{{ $payment->paid_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td><td>{{ $payment->recorder?->name ?? 'Former account' }}</td><td>@if($filters['view'] === 'integrity')<x-ui.badge tone="danger" icon="alert">Payment integrity issue</x-ui.badge>@else<x-ui.badge tone="ok" icon="check">Paid</x-ui.badge>@endif</td><td class="text-end">@if($payment->reservation)<a class="btn btn-ghost btn-sm" href="{{ route('admin.reservations.show', $payment->reservation_id) }}" aria-label="View Request #{{ $payment->reservation_id }}">View details</a>@else Unavailable reservation @endif</td></tr>@endforeach
            </tbody></table></div>
            <div class="report-pagination"><span>{{ $report['payments']->total() }} matching {{ $filters['view'] === 'integrity' ? 'payments that need checking' : 'valid payments' }}</span>{{ $report['payments']->links('pagination.civic') }}</div>
        </x-ui.card>
    @endif
</div>
@endsection
