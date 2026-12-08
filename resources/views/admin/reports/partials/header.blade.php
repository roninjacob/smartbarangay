{{-- Shared report header (06F): report name, one-line explanation, the selected range, Print and Download CSV.
     The print header below it is hidden on screen and starts every printed page set (A4, see reports.css).
     Data: ReportPagePresenter ($page). --}}
<header class="rp-hero" aria-labelledby="report-title" data-reveal>
    <div class="rp-hero-text">
        <p class="rp-eyebrow"><x-app-icon name="chart"/>Reports &amp; Analytics</p>
        <h2 class="rp-title" id="report-title">{{ $page->title() }}</h2>
        <p class="rp-explain">{{ $page->explanation() }}</p>
        <p class="rp-range-pill"><x-app-icon name="calendar"/><span>{{ $page->range() }}</span></p>
    </div>
    @if($report)
        <div class="rp-hero-actions">
            <button type="button" class="btn btn-secondary" data-report-print><x-app-icon name="print"/>Print</button>
            <a class="btn btn-primary" href="{{ $page->csvUrl() }}"><x-app-icon name="download"/>Download CSV</a>
        </div>
    @endif
</header>
<div class="rp-print-head" data-report-print-head>
    <p class="rp-print-org">Barangay Calayo, Nasugbu, Batangas · SmartBarangay</p>
    <p class="rp-print-title">{{ $page->title() }}</p>
    <p class="rp-print-meta">{{ $page->range() }} · Philippine time · Printed {{ $page->printedAt() }}</p>
</div>
