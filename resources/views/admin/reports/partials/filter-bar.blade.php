{{--
    Iisang filter bar para sa lahat ng report: period presets, Custom range, range sa salita at chips na
    matatanggal. Data: ReportPagePresenter ($page).
--}}
<section class="ui-card rp-filters" aria-label="Report filters" data-reveal>
    <div class="rp-filter-row">
        <nav aria-label="Reporting period">
            <ul class="rv-chips rp-presets">
                @foreach($page->presets() as $preset)
                    <li><a class="rv-chip" href="{{ $preset['url'] }}" @if($preset['current']) aria-current="true" @endif data-report-preset="{{ $preset['key'] }}">{{ $preset['label'] }}</a></li>
                @endforeach
            </ul>
        </nav>
        <details class="rp-custom" @if($page->customOpen() || $errors->has('start') || $errors->has('end')) open @endif>
            <summary class="rv-chip" @if($page->customOpen()) aria-current="true" @endif><x-app-icon name="calendar"/>Custom</summary>
            <form method="GET" action="{{ route('admin.reports.'.$reportKind) }}" class="rp-custom-form">
                <input type="hidden" name="period" value="custom">
                @if(($filters['view'] ?? 'valid') !== 'valid')<input type="hidden" name="view" value="{{ $filters['view'] }}">@endif
                <div class="rp-custom-field"><label class="form-label" for="report-start">From</label><input class="form-control @error('start') is-invalid @enderror" id="report-start" name="start" type="date" required value="{{ old('start', $page->customStart()) }}"></div>
                <div class="rp-custom-field"><label class="form-label" for="report-end">To (included)</label><input class="form-control @error('end') is-invalid @enderror" id="report-end" name="end" type="date" required value="{{ old('end', $page->customEnd()) }}"></div>
                <button class="btn btn-primary" type="submit">Show report</button>
            </form>
        </details>
    </div>
    @if($errors->any())
        <div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><div><strong>Please correct the filters. No report totals are shown.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div></div>
    @endif
    <div class="rp-applied">
        <p class="rp-range"><strong>{{ $page->range() }}</strong> · Philippine time · <span class="text-secondary" data-report-scope>All recorded requests are included.</span></p>
        @if($page->chips() !== [])
            <ul class="rp-chips" aria-label="Applied filters">
                @foreach($page->chips() as $chip)
                    <li><a class="rp-chip" href="{{ $chip['url'] }}" aria-label="Remove filter {{ $chip['label'] }}">{{ $chip['label'] }}<x-app-icon name="close"/></a></li>
                @endforeach
                <li><a class="rp-reset" href="{{ $page->resetUrl() }}">Reset to This month</a></li>
            </ul>
        @endif
    </div>
</section>
