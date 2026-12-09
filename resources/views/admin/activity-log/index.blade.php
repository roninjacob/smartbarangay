@extends('layouts.authenticated')
@section('dashboard')
{{-- Activity log (06G): every recorded event in one read-only timeline, newest first, Philippine time. Filters live
     in the query string; each entry opens to show old -> new values and, for sign-ins, the IP address and device.
     Data: paginated ActivityEntryPresenter arrays ($activities) and ActivityLogPagePresenter ($page). --}}
<div class="report-page al-page" data-activity-log>
    <header class="rp-hero" aria-labelledby="activity-heading" data-reveal>
        <div class="rp-hero-text">
            <p class="rp-eyebrow"><x-app-icon name="history"/>Insights</p>
            <h2 class="rp-title" id="activity-heading">Everything that happened in SmartBarangay</h2>
            <p class="rp-explain">Sign-ins, requests, payments, check-ins, certificates, settings, resident accounts and downloads in one timeline. Entries are permanent: nobody can edit or delete them.</p>
            <p class="rp-range-pill"><x-app-icon name="calendar"/><span>{{ $page->range() }}</span></p>
        </div>
        <div class="rp-hero-actions">
            <a class="btn btn-primary" href="{{ $page->csvUrl() }}"><x-app-icon name="download"/>Download CSV</a>
        </div>
    </header>

    <section @class(['ui-card', 'al-security', 'is-alert' => $problems['alert']]) aria-labelledby="al-security-title" data-reveal>
        <span class="al-security-icon" aria-hidden="true"><x-app-icon :name="$problems['alert'] ? 'alert' : 'lock'"/></span>
        <div class="al-security-text">
            <h3 id="al-security-title">Sign-in problems · {{ $page->range() }}</h3>
            @if($problems['alert'])
                <p><strong>{{ number_format($problems['failed']) }}</strong> failed {{ $problems['failed'] === 1 ? 'sign-in' : 'sign-ins' }} and <strong>{{ number_format($problems['throttled']) }}</strong> blocked {{ $problems['throttled'] === 1 ? 'attempt' : 'attempts' }} (too many tries).</p>
            @else
                <p>No failed or blocked sign-ins in this range.</p>
            @endif
        </div>
        <a class="btn btn-outline-primary btn-sm" href="{{ $problems['url'] }}">Show sign-in events</a>
    </section>

    <section class="ui-card rp-filters" aria-label="Activity filters" data-reveal>
        <div class="rp-filter-row">
            <nav aria-label="Activity dates">
                <ul class="rv-chips rp-presets">
                    @foreach($page->presets() as $preset)
                        <li><a class="rv-chip" href="{{ $preset['url'] }}" @if($preset['current']) aria-current="true" @endif data-activity-filter>{{ $preset['label'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <details class="rp-custom" @if($page->customOpen() || $errors->has('start') || $errors->has('end')) open @endif>
                <summary class="rv-chip" @if($page->customOpen()) aria-current="true" @endif><x-app-icon name="calendar"/>Custom</summary>
                <form method="GET" action="{{ route('admin.activity-log.index') }}" class="rp-custom-form" data-activity-filter>
                    <input type="hidden" name="period" value="custom">
                    @foreach($page->hidden(['period', 'start', 'end']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <div class="rp-custom-field"><label class="form-label" for="al-start">From</label><input class="form-control @error('start') is-invalid @enderror" id="al-start" name="start" type="date" required value="{{ old('start', $page->customStart()) }}"></div>
                    <div class="rp-custom-field"><label class="form-label" for="al-end">To (included)</label><input class="form-control @error('end') is-invalid @enderror" id="al-end" name="end" type="date" required value="{{ old('end', $page->customEnd()) }}"></div>
                    <button class="btn btn-primary" type="submit">Show activity</button>
                </form>
            </details>
        </div>
        <form method="GET" action="{{ route('admin.activity-log.index') }}" class="rp-log-form" data-activity-filter>
            @foreach($page->hidden(['search', 'category', 'actor']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <div class="rp-custom-field rp-log-search"><label class="form-label" for="al-search">Search</label><input class="form-control" id="al-search" name="search" type="search" maxlength="100" value="{{ $page->filters()['search'] ?? '' }}" placeholder="Name, request #, service, IP or event"></div>
            <div class="rp-custom-field"><label class="form-label" for="al-category">Category</label><select class="form-select" id="al-category" name="category"><option value="">All categories</option>@foreach($page->categories() as $category)<option value="{{ $category->value }}" @selected(($page->filters()['category'] ?? '') === $category->value)>{{ $category->label() }}</option>@endforeach</select></div>
            <div class="rp-custom-field"><label class="form-label" for="al-actor">By admin</label><select class="form-select" id="al-actor" name="actor"><option value="">Anyone</option>@foreach($page->admins() as $admin)<option value="{{ $admin->id }}" @selected((string) ($page->filters()['actor'] ?? '') === (string) $admin->id)>{{ $admin->name }}</option>@endforeach</select></div>
            <button type="submit" class="btn btn-primary">Apply filters</button>
        </form>
        @if($errors->any())
            <div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><div><strong>Please correct the filters.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div></div>
        @endif
        <div class="rp-applied">
            <p class="rp-range"><strong>{{ $page->range() }}</strong> · Philippine time · {{ number_format($activities->total()) }} {{ $activities->total() === 1 ? 'entry' : 'entries' }}</p>
            @if($page->chips() !== [])
                <ul class="rp-chips" aria-label="Applied filters">
                    @foreach($page->chips() as $chip)
                        <li><a class="rp-chip" href="{{ $chip['url'] }}" aria-label="Remove filter {{ $chip['label'] }}" data-activity-filter>{{ $chip['label'] }}<x-app-icon name="close"/></a></li>
                    @endforeach
                    <li><a class="rp-reset" href="{{ route('admin.activity-log.index') }}" data-activity-filter>Clear all</a></li>
                </ul>
            @endif
        </div>
    </section>

    <x-ui.card title="Timeline" heading-id="al-list-title" subtitle="Newest first. Open an entry to see what changed, who did it and, for sign-ins, the IP address and device." :padded="false" class="al-card" data-reveal>
        <div class="al-results" data-activity-results aria-live="polite">
            @if($activities->isEmpty())
                <x-ui.empty-state title="No matching activity" illustration="inbox"><p>Try another date, category or search. Clearing the filters shows every entry ever recorded.</p><a href="{{ route('admin.activity-log.index') }}" class="btn btn-outline-primary">Show all activity</a></x-ui.empty-state>
            @else
                <ol class="al-list" aria-labelledby="al-list-title">
                    @foreach($activities as $entry)
                        <li class="al-item is-{{ $entry['category']->value }}">
                            <details class="al-entry">
                                <summary class="al-row">
                                    <span class="al-when">@if($entry['time'])<time datetime="{{ $entry['time']->toIso8601String() }}" title="{{ $entry['exact'] }}"><b>{{ $entry['relative'] }}</b><span>{{ $entry['exact'] }}</span></time>@else<span>{{ $entry['exact'] }}</span>@endif</span>
                                    <span class="al-category"><span class="al-category-icon" aria-hidden="true"><x-app-icon :name="$entry['category']->icon()"/></span><span>{{ $entry['category']->label() }}</span></span>
                                    <span class="al-what"><b>{{ $entry['label'] }}</b><span>{{ $entry['summary'] }}</span></span>
                                    <span class="al-actor"><span class="visually-hidden">By </span>{{ $entry['actor']['name'] }}@if($entry['actor']['role'])<small>{{ $entry['actor']['role'] }}</small>@endif</span>
                                    <x-app-icon name="chevron" class="al-chevron"/>
                                </summary>
                                <div class="al-panel">
                                    <dl class="al-facts">
                                        <div><dt>When</dt><dd>{{ $entry['exact'] }} (Philippine time)</dd></div>
                                        <div><dt>By</dt><dd>{{ $entry['actor']['name'] }}@if($entry['actor']['role']) · {{ $entry['actor']['role'] }}@endif</dd></div>
                                        @if($entry['target'])<div><dt>About</dt><dd>@if($entry['target']['url'])<a href="{{ $entry['target']['url'] }}">{{ $entry['target']['label'] }}</a>@else{{ $entry['target']['label'] }}@endif</dd></div>@endif
                                        @if($entry['ip'])<div><dt>IP address</dt><dd>{{ $entry['ip'] }}</dd></div><div><dt>Device</dt><dd>{{ $entry['device'] }}</dd></div>@endif
                                    </dl>
                                    @if($entry['details'] !== [])
                                        <table class="al-diff">
                                            <caption class="visually-hidden">What changed</caption>
                                            <thead><tr><th scope="col">Detail</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                                            <tbody>
                                            @foreach($entry['details'] as $detail)
                                                <tr><th scope="row">{{ $detail['field'] }}</th><td class="al-old">{{ $detail['old'] ?? '—' }}</td><td class="al-new">{{ $detail['new'] ?? '(removed)' }}</td></tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    @endif
                                    @if($entry['note'])<p class="al-note"><b>Note:</b> {{ $entry['note'] }}</p>@endif
                                    @if($entry['resident_id'])<a class="al-more" href="{{ $page->residentUrl($entry['resident_id']) }}" data-activity-filter><x-app-icon name="history"/>All activity for {{ $entry['resident_name'] }}</a>@endif
                                </div>
                            </details>
                        </li>
                    @endforeach
                </ol>
                <div class="report-pagination"><span>Showing {{ number_format($activities->firstItem()) }}–{{ number_format($activities->lastItem()) }} of {{ number_format($activities->total()) }} entries</span>{{ $activities->links('pagination.civic') }}</div>
            @endif
        </div>
    </x-ui.card>
</div>
@endsection
