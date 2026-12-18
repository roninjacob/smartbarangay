{{--
    Shared na header ng report: pangalan, isang linyang paliwanag, napiling range, Print at Download CSV.
    Nakatago sa screen ang print header sa ilalim at nasa simula ng bawat printout (A4, tingnan ang
    reports.css). Data: ReportPagePresenter ($page).
--}}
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
