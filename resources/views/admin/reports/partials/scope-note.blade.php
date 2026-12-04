{{-- $reportManifestConfigured comes from the report composer; $report['excluded'] is this report's excluded count. --}}
<span class="text-secondary" data-report-scope>{{ $reportManifestConfigured ? $report['excluded'].' test '.($report['excluded'] === 1 ? 'record is' : 'records are').' excluded from this report.' : 'All recorded requests are included.' }}</span>
