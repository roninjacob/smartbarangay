@extends('layouts.authenticated')
@section('dashboard')
{{-- Screen 1 of docs/design/direction-d.html: greeting banner with the drawn illustration, attention items,
     four stats, today's appointments by session, quick actions. Data: AdminDashboardPresenter. --}}
<section class="dash-banner" aria-labelledby="welcome-heading" data-reveal>
    <div class="dash-banner-copy">
        <h2 id="welcome-heading">{{ $home->greeting() }}</h2>
        <p><time datetime="{{ $home->date()->toDateString() }}">{{ $home->date()->format('l, F j, Y') }}</time> · Philippine time · <span data-office-line>{{ $home->officeLine() }}</span></p>
        <div class="dash-banner-actions">
            <a class="btn btn-secondary" href="{{ route('admin.qr-verification.index') }}"><x-app-icon name="qr"/>Scan QR ticket</a>
            <a class="btn btn-primary" href="{{ route('admin.reservations.index', ['followup' => 'awaiting_review']) }}">Review requests<x-app-icon name="arrow"/></a>
        </div>
    </div>
    <x-ui.illustration name="greeting" class="dash-banner-illus"/>
</section>

<x-attention-panel :items="$attention" empty="All caught up." subtitle="Ordered by what to do first" data-reveal/>

<section class="ui-stats" aria-label="This month at a glance" data-reveal-group>
    @foreach($home->stats() as $stat)
        <x-ui.stat :label="$stat['label']" :value="$stat['value']" :formatted="$stat['formatted']" :icon="$stat['icon']" :note="$stat['note']" :prefix="$stat['prefix']" :decimals="$stat['decimals']" data-reveal data-dashboard-stat/>
    @endforeach
</section>
<p class="dash-collections" data-reveal>{{ $home->collectionsToday() }}</p>
@if($home->integrityIssues() > 0)<p class="alert alert-danger" role="alert">Payment integrity issues detected ({{ $home->integrityIssues() }}). Collections exclude inconsistent payment records. Review Reservation Details.</p>@endif

<div class="u-grid-2">
    <x-ui.card title="Today's appointments" :subtitle="$home->appointmentSummary()" data-reveal>
        <x-slot:actions><a class="btn btn-ghost" href="{{ route('admin.schedules.calendar') }}">Open calendar<x-app-icon name="arrow"/></a></x-slot:actions>
        @forelse($home->appointmentGroups() as $group)
            <section class="dash-session" aria-labelledby="dash-session-{{ $loop->index }}" data-appointment-group>
                <header class="dash-session-head">
                    <h3 id="dash-session-{{ $loop->index }}">{{ $group['title'] }} · {{ $group['range'] }}</h3>
                    @if($group['booked'])<span>{{ $group['booked'] }}</span>@endif
                </header>
                @if($group['rows'] === [])
                    <p class="dash-appt-empty">No appointments in this session.</p>
                @else
                    <ul class="dash-appts">
                        @foreach($group['rows'] as $row)
                            <li>
                                <a class="dash-appt" href="{{ route('admin.reservations.show', $row['reservation']) }}" data-appointment-row>
                                    <span class="app-avatar" aria-hidden="true">{{ $row['reservation']->user->initials() }}</span>
                                    <span class="min-w-0"><b>{{ $row['name'] }}</b><small>{{ $row['service'] }} · #{{ $row['reservation']->id }}</small></span>
                                    <x-ui.status-badge :status="$row['reservation']->status"/>
                                    <small class="dash-appt-state is-{{ $row['tone'] }}">{{ $row['checkin'] }}</small>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @empty
            <x-ui.empty-state title="No appointments today" illustration="calendar"><p>No office sessions or bookings are on today's calendar.</p></x-ui.empty-state>
        @endforelse
    </x-ui.card>
    <x-ui.card title="Quick actions" data-reveal>
        <nav class="dash-quick" aria-label="Quick actions">
            @foreach($home->quickActions() as $action)
                <a class="u-lift" href="{{ $action['href'] }}"><span class="dash-quick-icon" aria-hidden="true"><x-app-icon :name="$action['icon']"/></span><span class="min-w-0">{{ $action['label'] }}<small>{{ $action['note'] }}</small></span><x-app-icon name="arrow" class="dash-quick-arrow"/></a>
            @endforeach
        </nav>
    </x-ui.card>
</div>
@endsection
