@extends('layouts.authenticated')
@section('dashboard')
{{-- Collections in the shared Reports layout (06F, mockup screen 3): header, filter bar, KPIs, the collections
     line and the by-service bars (each with View data), the service breakdown and the payment table.
     Data: ReportPagePresenter ($page) and ReportChartPresenter charts over CollectionReports. --}}
<div class="report-page" data-report="collections">
    @include('admin.reports.partials.header')
    @include('admin.reports.partials.filter-bar', ['reportKind' => 'collections'])
    @if($reportError)<div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><p class="m-0">{{ $reportError }}</p></div>@endif
    @if($report)
        @include('admin.reports.partials.kpis')
        @if($report['integrity_count'] > 0)
            <div class="pf-alert rp-alert-danger" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><p class="m-0">{{ $report['integrity_count'] }} {{ $report['integrity_count'] === 1 ? 'payment needs' : 'payments need' }} checking in this period: the recorded amount does not match the request's fee. They are left out of all totals and charts. <a href="{{ $page->url(['view' => 'integrity', 'page' => null]) }}#collection-table-heading">Review them</a>.</p></div>
        @endif

        @if($report['voided_count'] > 0)<p class="app-note" data-voided-count>{{ $report['voided_count'] }} void {{ $report['voided_count'] === 1 ? 'payment was' : 'payments were' }} recorded by mistake in this period and {{ $report['voided_count'] === 1 ? 'is' : 'are' }} not counted.</p>@endif
        <section class="report-charts" aria-label="Charts">
            <x-ui.chart-card :title="$overTime['title'] ?? 'Collections over time'" :subtitle="'Fees collected per '.$report['bucket'].'. Missing '.$report['bucket'].'s count as zero.'" data-reveal>
                @if($overTime)
                    <x-ui.chart-line :chart="$overTime" label="Valid collections over time"/>
                    <x-ui.chart-data :table="$overTime['table']" summary="View exact chart dates and amounts" :caption="'Valid payments per '.$report['bucket'].', Philippine time'"/>
                @else
                    <x-ui.empty-state title="No valid recorded collections in this period." illustration="calendar"><p>Choose another period above.</p></x-ui.empty-state>
                @endif
            </x-ui.chart-card>
            <x-ui.chart-card :title="$byService['title'] ?? 'Collections by service'" subtitle="Top 5 services by amount collected, plus Other services." data-reveal>
                @if($byService)
                    <x-ui.chart-bars :chart="$byService" label="Collections by service"/>
                    <x-ui.chart-data :table="$byService['table']" caption="Amount collected by service"/>
                @else
                    <x-ui.empty-state title="No services with valid collections."/>
                @endif
            </x-ui.chart-card>
        </section>

        <x-ui.card icon="services" title="Complete Service Breakdown" subtitle="Every service in the collections above, including inactive services. Names are the current service names." :padded="false" data-reveal>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Complete collection service breakdown"><table class="table"><caption class="visually-hidden">Service totals add up to the amount collected.</caption><thead><tr><th scope="col">Service</th><th scope="col" class="num">Payments</th><th scope="col" class="num">Amount collected</th></tr></thead><tbody>@forelse($report['services'] as $row)<tr><th scope="row">{{ $row['name'] }}</th><td class="num">{{ number_format($row['count']) }}</td><td class="num">{{ \App\Support\ServiceFee::format($row['amount']) }}</td></tr>@empty<tr><td colspan="3">No collections by service in this period.</td></tr>@endforelse</tbody><tfoot><tr><th scope="row">Total</th><td class="num">{{ number_format($report['count']) }}</td><td class="num">{{ \App\Support\ServiceFee::format($report['amount']) }}</td></tr></tfoot></table></div>
        </x-ui.card>

        <x-ui.card icon="cash" :title="$filters['view'] === 'integrity' ? 'Needs checking' : 'Valid Payments'" heading-id="collection-table-heading" :subtitle="'Newest first. Download CSV has every matching '.($filters['view'] === 'integrity' ? 'payment that needs checking' : 'valid payment').', not just this page.'" :padded="false" class="rp-table-card" data-reveal>
            <div class="report-table-tools">
                <nav class="rv-chips" aria-label="Payment table view">@foreach(['valid' => 'Valid Payments', 'integrity' => 'Needs checking'] as $value => $label)<a class="rv-chip" href="{{ $page->url(['view' => $value, 'page' => null]) }}#collection-table-heading" @if($filters['view'] === $value) aria-current="page" @endif>{{ $label }} <span class="rv-status-tab-count">{{ number_format($value === 'valid' ? $report['count'] : $report['integrity_count']) }}</span></a>@endforeach</nav>
                <p class="app-note mb-0">{{ $filters['view'] === 'integrity' ? 'These recorded amounts are not included in collections. This report cannot correct or overwrite payments.' : 'Valid payments only. The cards and charts above stay the same when you switch tables.' }}</p>
            </div>
            @if($report['payments']->isEmpty())
                <x-ui.empty-state :title="$filters['view'] === 'integrity' ? 'Nothing needs checking.' : 'No payments to list.'" illustration="inbox"><p>{{ $filters['view'] === 'integrity' ? 'Every payment in '.$page->range().' matches its fee.' : 'No valid payments were recorded in '.$page->range().'.' }}</p></x-ui.empty-state>
            @else
                <div class="table-responsive collection-table" tabindex="0" role="region" aria-label="Recorded payments; scroll sideways on small screens"><table class="table align-middle"><caption class="visually-hidden">Newest payment time first, Philippine time</caption><thead><tr><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col" class="num">Amount</th><th scope="col">Paid at</th><th scope="col">Recorded by</th><th scope="col">Status</th><th scope="col" class="rp-noprint"><span class="visually-hidden">Action</span></th></tr></thead><tbody>
                @foreach($report['payments'] as $payment)<tr><th scope="row">Request #{{ $payment->reservation_id }}</th><td>{{ $payment->reservation?->submitted_name ?? 'Former account' }}</td><td>{{ $payment->reservation?->service?->name ?? 'Unavailable service' }}</td><td class="num">{{ \App\Support\ServiceFee::format($payment->amount) }}</td><td>{{ $payment->paid_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td><td>{{ $payment->recorder?->name ?? 'Former account' }}</td><td>@if($filters['view'] === 'integrity')<x-ui.badge tone="danger" icon="alert">Payment integrity issue</x-ui.badge>@else<x-ui.badge tone="ok" icon="check">Paid</x-ui.badge>@endif @if($payment->reservation?->closed_without_release)<small class="d-block text-secondary">Request closed without release</small>@endif</td><td class="text-end rp-noprint">@if($payment->reservation)<a class="btn btn-ghost btn-sm" href="{{ route('admin.reservations.show', $payment->reservation_id) }}" aria-label="View Request #{{ $payment->reservation_id }}">View details</a>@else Unavailable reservation @endif</td></tr>@endforeach
                </tbody></table></div>
            @endif
            <div class="report-pagination"><span>{{ number_format($report['payments']->total()) }} matching {{ $filters['view'] === 'integrity' ? 'payments that need checking' : 'valid payments' }}</span>{{ $report['payments']->links('pagination.civic') }}</div>
        </x-ui.card>
    @endif
</div>
@endsection
