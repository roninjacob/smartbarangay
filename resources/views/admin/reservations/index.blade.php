{{-- Listahan ng requests ni admin (may status tabs at filters). --}}
@extends('layouts.authenticated')
@section('dashboard')
<x-ui.page-hero heading-id="requests-heading" eyebrow="Daily work" icon="inbox" title="Every document request, from submitted to released" art="requests"
    text="Review resident requests, process their status and follow up on appointments.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('admin.qr-verification.index') }}"><x-app-icon name="qr"/>Scan QR ticket</a>
        <a class="btn btn-primary" href="{{ $list->reviewUrl() }}">Start reviewing<x-app-icon name="arrow"/></a>
    </x-slot:actions>
</x-ui.page-hero>

<section class="ui-stats is-3" aria-label="All requests overview" data-reveal-group>
    <x-ui.stat compact label="Needs review" :value="$overview->needs_review" icon="status" note="Pending and Under Review" class="tone-pending" :href="$list->reviewUrl()" data-reveal/>
    <x-ui.stat compact label="Ready for pickup" :value="$overview->ready_for_pickup" icon="bag" note="Waiting for the resident to collect" class="tone-ready_for_pickup" :href="$list->readyUrl()" data-reveal/>
    <x-ui.stat compact label="Completed today" :value="$overview->completed_today" icon="check" note="Released today, Philippine time" class="tone-completed" data-reveal/>
</section>

<section class="dashboard-panel rv-worklist" aria-labelledby="admin-reservations-heading">
    <div class="dashboard-panel-heading">
        <h2 id="admin-reservations-heading"><span class="panel-icon" aria-hidden="true"><x-app-icon name="document"/></span>Resident requests</h2>
        <span class="panel-count">{{ number_format($reservations->total()) }} {{ \Illuminate\Support\Str::plural('request', $reservations->total()) }}</span>
    </div>
    <nav class="rv-status-tabs" aria-label="Filter requests by status" data-status-tabs>
        @foreach($list->statusTabs() as $tab)
            <a href="{{ $tab['href'] }}" class="rv-chip tone-{{ $tab['tone'] }}" @if($tab['current']) aria-current="page" @endif data-status-tab="{{ $tab['tone'] }}"><span class="rv-chip-dot" aria-hidden="true"></span>{{ $tab['label'] }} <span class="rv-status-tab-count">{{ number_format($tab['count']) }}</span></a>
        @endforeach
    </nav>
    @if($list->spread() !== [])
        <div class="rv-flow" aria-hidden="true">@foreach($list->spread() as $part)<span class="tone-{{ $part['tone'] }}" style="--count: {{ $part['count'] }}"></span>@endforeach</div>
    @endif
    <div class="rv-toolbar">
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form method="GET" action="{{ route('admin.reservations.index') }}" class="rv-filter rv-request-search" data-worklist-filters>
            @if($list->currentStatus())<input type="hidden" name="status" value="{{ $list->currentStatus() }}">@endif
            <div class="rv-filter-search"><label class="form-label" for="search">Search</label><input class="form-control" id="search" name="search" type="search" maxlength="255" value="{{ $filters['search'] ?? '' }}" placeholder="Resident name or service"></div>
            <div>
                <label class="form-label" for="request-service">Service</label>
                <select class="form-select" id="request-service" name="service">
                    <option value="">All services</option>
                    @foreach($services as $service)
                        <option value="{{ $service->id }}" @selected((int) ($filters['service'] ?? 0) === $service->id)>{{ $service->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label class="form-label" for="request-date">Appointment date</label><input class="form-control" id="request-date" name="date" type="date" value="{{ $filters['date'] ?? '' }}"></div>
            <div>
                <label class="form-label" for="request-followup">Follow-up</label>
                <select class="form-select" id="request-followup" name="followup">
                    <option value="">All follow-ups</option>
                    @foreach($followups as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['followup'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rv-filter-actions"><button type="submit" class="btn btn-primary"><x-app-icon name="search"/> Search</button><a href="{{ route('admin.reservations.index') }}" class="btn btn-secondary">Clear filters</a></div>
        </form>
    </div>

    @if($reservations->isEmpty())
        <x-ui.empty-state :title="$list->emptyTitle()" illustration="inbox"><p>Try another search or status, or return to the full list.</p><a href="{{ route('admin.reservations.index') }}" class="btn btn-outline-primary">View all reservations</a></x-ui.empty-state>
    @else
        <x-ui.table label="Reservation requests table" caption="Resident requests, services, historical appointments, current status and review actions." table-class="rv-worklist-table" data-request-table>
            <thead><tr><th scope="col">Resident / request</th><th scope="col">Service</th><th scope="col">Appointment</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
            <tbody>@foreach($reservations as $reservation)
                <tr data-request-row>
                    <th scope="row"><div class="rv-person"><x-resident-avatar :user="$reservation->user" :initials="true"/><div><span class="rv-person-name">{{ $reservation->submitted_name }}</span>@if($reservation->renamed_to)<span class="reservation-reference">Now: {{ $reservation->renamed_to }}</span>@endif<span class="reservation-reference">Request #{{ $reservation->id }} · Submitted <time datetime="{{ $reservation->created_at->toIso8601String() }}">{{ $reservation->created_at->timezone('Asia/Manila')->format('M j, Y') }}</time></span></div></div></th>
                    <td class="rv-cell-service" data-label="Service"><span class="reservation-service">{{ $reservation->service->name }}</span></td>
                    <td data-label="Appointment"><div class="rv-appt"><span class="rr-date-chip" aria-hidden="true"><small>{{ $reservation->appointment->date->format('M') }}</small>{{ $reservation->appointment->date->format('j') }}</span><div><time class="rv-time" datetime="{{ $reservation->appointment->date->toDateString() }}">{{ $reservation->appointment->date->format('M j, Y') }}</time><span class="reservation-reference">{{ $reservation->appointment_time_range }}</span></div></div></td>
                    <td data-label="Status"><x-ui.status-badge :status="$reservation->status"/>@if($reservation->needsCorrection())<span class="reservation-reference">Waiting for the resident's correction</span>@elseif($reservation->wasCorrected())<span class="reservation-reference">Corrected by the resident</span>@endif @if($reservation->closed_without_release)<span class="reservation-reference">Closed without release</span>@endif @if($reservation->messageThread?->unread_count)<x-ui.badge class="msg-unread" tone="danger" icon="mail" data-unread-messages>{{ $reservation->messageThread->unread_count }} new</x-ui.badge>@endif</td>
                    <td class="rv-row-action">
                        @if(array_key_exists($reservation->id, $markMissed))
                            @if($markMissed[$reservation->id] === null)
                                <div class="mb-2">@include('admin.reservations.mark-missed', ['compact' => true])</div>
                            @else
                                <p class="app-note text-start mb-2">Mark as missed: {{ $markMissed[$reservation->id] }}</p>
                            @endif
                        @endif
                        <a href="{{ route('admin.reservations.show', $reservation) }}" class="recent-open" aria-label="View request #{{ $reservation->id }}"><span class="rv-row-label">View request</span><x-app-icon name="arrow"/></a>
                    </td>
                </tr>
            @endforeach</tbody>
        </x-ui.table>
        <div class="rv-pagination"><span class="app-note">Showing {{ $reservations->firstItem() }}–{{ $reservations->lastItem() }} of {{ $reservations->total() }} reservations</span>{{ $reservations->links('pagination.civic') }}</div>
    @endif
</section>
@endsection
