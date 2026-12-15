{{-- Shared report header (06F): report name, one-line explanation, the selected range, Print and Download CSV.
     The print header below it is hidden on screen and starts every printed page set (A4, see reports.css).
     Data: ReportPagePresenter ($page). --}}
<x-ui.page-hero heading-id="report-title" eyebrow="Reports & Analytics" icon="chart" :title="$page->title()" :text="$page->explanation()" :pill="$page->range()">
    @if($report)
        <x-slot:actions>
            <button type="button" class="btn btn-secondary" data-report-print><x-app-icon name="print"/>Print</button>
            <a class="btn btn-primary" href="{{ $page->csvUrl() }}"><x-app-icon name="download"/>Download CSV</a>
        </x-slot:actions>
    @endif
</x-ui.page-hero>
<div class="rp-print-head" data-report-print-head>
    <p class="rp-print-org">Barangay Calayo, Nasugbu, Batangas · SmartBarangay</p>
    <p class="rp-print-title">{{ $page->title() }}</p>
    <p class="rp-print-meta">{{ $page->range() }} · Philippine time · Printed {{ $page->printedAt() }}</p>
</div>
