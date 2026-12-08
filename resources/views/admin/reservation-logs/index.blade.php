@extends('layouts.authenticated')
@section('dashboard')
{{-- Activity log in the shared Reports layout (06F): header, filter bar (date presets, activity, status, admin,
     search, removable chips) and a timeline-style table, newest first. Read-only; data from
     ReservationActivityTimeline and ReservationLogPagePresenter ($page). --}}
<div class="report-page rp-logs" data-report="logs">
    <header class="rp-hero" aria-labelledby="logs-heading" data-reveal>
        <div class="rp-hero-text">
            <p class="rp-eyebrow"><x-app-icon name="history"/>Insights</p>
            <h2 class="rp-title" id="logs-heading">Reservation activity across Barangay Calayo</h2>
            <p class="rp-explain">Every step of every request: submitted, status changes, QR, certificates, check-ins and payments. Read-only, newest first, Philippine time.</p>
            <p class="rp-range-pill"><x-app-icon name="calendar"/><span>{{ $page->range() }}</span></p>
        </div>
    </header>

    <section class="ui-card rp-filters" aria-label="Activity filters" data-reveal>
        <div class="rp-filter-row">
            <nav aria-label="Activity dates">
                <ul class="rv-chips rp-presets">
                    @foreach($page->presets() as $preset)
                        <li><a class="rv-chip" href="{{ $preset['url'] }}" @if($preset['current']) aria-current="true" @endif data-report-preset="{{ $preset['key'] }}">{{ $preset['label'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <details class="rp-custom" @if($page->customOpen() || $errors->has('start') || $errors->has('end')) open @endif>
                <summary class="rv-chip" @if($page->customOpen()) aria-current="true" @endif><x-app-icon name="calendar"/>Custom</summary>
                <form method="GET" action="{{ route('admin.reservation-logs.index') }}" class="rp-custom-form">
                    <input type="hidden" name="period" value="custom">
                    @foreach($page->hidden(['period', 'start', 'end']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <div class="rp-custom-field"><label class="form-label" for="log-start">From</label><input class="form-control @error('start') is-invalid @enderror" id="log-start" name="start" type="date" required value="{{ old('start', $page->customStart()) }}"></div>
                    <div class="rp-custom-field"><label class="form-label" for="log-end">To (included)</label><input class="form-control @error('end') is-invalid @enderror" id="log-end" name="end" type="date" required value="{{ old('end', $page->customEnd()) }}"></div>
                    <button class="btn btn-primary" type="submit">Show activity</button>
                </form>
            </details>
        </div>
        <form method="GET" action="{{ route('admin.reservation-logs.index') }}" class="rp-log-form">
            @foreach($page->hidden(['search', 'type', 'status', 'actor']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <div class="rp-custom-field rp-log-search"><label class="form-label" for="log-search">Search</label><input class="form-control" id="log-search" name="search" type="search" maxlength="255" value="{{ $filters['search'] ?? '' }}" placeholder="Request #, resident or service"></div>
            <div class="rp-custom-field"><label class="form-label" for="log-type">Activity</label><select class="form-select" id="log-type" name="type"><option value="">All activities</option>@foreach($page->types() as $type => $label)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $label }}</option>@endforeach</select></div>
            <div class="rp-custom-field"><label class="form-label" for="log-status">Changed to</label><select class="form-select" id="log-status" name="status"><option value="">Any status</option>@foreach($page->statuses() as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
            <div class="rp-custom-field"><label class="form-label" for="log-actor">By admin</label><select class="form-select" id="log-actor" name="actor"><option value="">Anyone</option>@foreach($page->admins() as $admin)<option value="{{ $admin->id }}" @selected((string) ($filters['actor'] ?? '') === (string) $admin->id)>{{ $admin->name }}</option>@endforeach</select></div>
            <button type="submit" class="btn btn-primary">Apply filters</button>
        </form>
        @if($errors->any())
            <div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><div><strong>Please correct the filters.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div></div>
        @endif
        <div class="rp-applied">
            <p class="rp-range"><strong>{{ $page->range() }}</strong> · Philippine time · {{ number_format($activities->total()) }} {{ $activities->total() === 1 ? 'activity' : 'activities' }}</p>
            @if($page->chips() !== [])
                <ul class="rp-chips" aria-label="Applied filters">
                    @foreach($page->chips() as $chip)
                        <li><a class="rp-chip" href="{{ $chip['url'] }}" aria-label="Remove filter {{ $chip['label'] }}">{{ $chip['label'] }}<x-app-icon name="close"/></a></li>
                    @endforeach
                    <li><a class="rp-reset" href="{{ route('admin.reservation-logs.index') }}">Clear all</a></li>
                </ul>
            @endif
        </div>
    </section>

    <x-ui.card title="Timeline" heading-id="logs-table-title" subtitle="What happened to each request, who did it and any note. Open a request to see its full history." :padded="false" class="rp-table-card" data-reveal>
        @if($activities->isEmpty())
            <x-ui.empty-state title="No matching activities" illustration="inbox"><p>Try another date, search or filter. Older requests may have only partial history.</p><a href="{{ route('admin.reservation-logs.index') }}" class="btn btn-outline-primary">View all activities</a></x-ui.empty-state>
        @else
            <div class="table-responsive report-table rp-log-table" tabindex="0" role="region" aria-label="Activity timeline; scroll sideways on small screens">
                <table class="table">
                    <caption class="visually-hidden">Reservation activity, newest first, Philippine time</caption>
                    <thead><tr><th scope="col">When</th><th scope="col">Request</th><th scope="col">Resident</th><th scope="col">What happened</th><th scope="col">By</th><th scope="col">Note</th></tr></thead>
                    <tbody>
                    @foreach($activities as $activity)
                        <tr class="rp-log-row is-{{ $activity['type'] }}">
                            <th scope="row" class="rp-log-when">@if($activity['timestamp'])<time datetime="{{ $activity['timestamp']->toIso8601String() }}"><b>{{ $activity['timestamp']->format('M j, Y') }}</b><span>{{ $activity['timestamp']->format('g:i A') }}</span></time>@else<span class="text-secondary">Time not recorded</span>@endif</th>
                            <td><div><a class="rp-log-request" href="{{ route('admin.reservations.show', $activity['reservation_id']) }}">Request #{{ $activity['reservation_id'] }}</a><small>{{ $activity['service'] }}</small></div></td>
                            <td>{{ $activity['resident'] }}</td>
                            <td><div class="rp-log-what">
                                @if($activity['type'] === 'status_changed' && $activity['to_status'])
                                    <span class="rp-log-flow">@if($activity['from_status'])<x-ui.status-badge :status="$activity['from_status']"/><x-app-icon name="arrow" class="rp-log-arrow"/>@endif<x-ui.status-badge :status="$activity['to_status']"/></span>
                                @else
                                    <span class="rp-log-event"><span class="rp-log-dot" aria-hidden="true"></span><b>{{ $activity['title'] }}</b></span>
                                    @if($activity['description'])<small>{{ $activity['description'] }}</small>@endif
                                @endif
                                @if($activity['qr_used'])<span class="rv-badge is-muted">QR marked Used</span>@endif
                                @if($activity['warning'])<small class="rp-log-warning">{{ $activity['warning'] }}</small>@endif
                            </div></td>
                            <td>{{ $activity['actor'] }}</td>
                            <td class="rp-log-note">@if($activity['note'])<details><summary>Processing note</summary><p>{{ $activity['note'] }}</p></details>@else<span class="text-secondary">None</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="report-pagination"><span>Showing {{ number_format($activities->firstItem()) }}–{{ number_format($activities->lastItem()) }} of {{ number_format($activities->total()) }} activities</span>{{ $activities->links('pagination.civic') }}</div>
        @endif
    </x-ui.card>
</div>
@endsection
