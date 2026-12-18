{{-- Dashboard ni admin. --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    Greeting banner na may drawing, attention items, apat na stats, appointments ngayon bawat session at quick
    actions. Data: AdminDashboardPresenter.
--}}
<section class="dash-banner scene-sky" aria-labelledby="welcome-heading" data-ambient data-reveal>
    <div class="dash-banner-copy">
        <p class="rp-eyebrow"><x-app-icon name="dashboard"/>Daily work</p>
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
        <x-ui.stat :label="$stat['label']" :value="$stat['value']" :formatted="$stat['formatted']" :icon="$stat['icon']" :note="$stat['note']" :prefix="$stat['prefix']" :decimals="$stat['decimals']" :href="$stat['href']" :class="'tone-'.$stat['tone']" data-reveal data-dashboard-stat/>
    @endforeach
</section>
<p class="dash-collections" data-reveal>{{ $home->collectionsToday() }}</p>
@if($home->integrityIssues() > 0)<p class="alert alert-danger" role="alert">Payment integrity issues detected ({{ $home->integrityIssues() }}). Collections exclude inconsistent payment records. Review Reservation Details.</p>@endif

<div class="u-grid-2 dash-grid">
    <x-ui.card class="dash-day" icon="calendar" title="Today's appointments" :subtitle="$home->appointmentSummary()" data-reveal>
        <x-slot:actions><a class="btn btn-ghost" href="{{ route('admin.schedules.calendar') }}">Open calendar<x-app-icon name="arrow"/></a></x-slot:actions>
        @forelse($home->appointmentGroups() as $group)
            <section class="dash-session" aria-labelledby="dash-session-{{ $loop->index }}" data-appointment-group>
                <header class="dash-session-head">
                    <svg class="session-coast" viewBox="0 0 76 48" aria-hidden="true">
                        <circle cx="39" cy="22" r="17" fill="#ffd479" opacity=".3"/>
                        <circle cx="39" cy="22" r="11" fill="#ffbf44"/>
                        <path d="M0 33 16 18 38 32 62 15 76 26V48H0Z" fill="#6aaac6"/>
                        <path d="M0 23 29 34 53 24 76 31V48H0Z" fill="#22558b"/>
                        <path d="M0 33Q9 29 19 33T38 33T57 33T76 33V48H0Z" fill="#348ab2"/>
                        <path d="M10 38h16m6 4h11m6-5h17" stroke="#d1f5ff" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <h3 id="dash-session-{{ $loop->index }}">{{ $group['title'] }}</h3>
                    @if($group['booked'])<span>{{ $group['booked'] }}</span>@endif
                </header>
                @if($group['rows'] === [])
                    <x-ui.nothing>No appointments in this session.</x-ui.nothing>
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
                @if($group['booked'])<div class="dash-session-foot"><span class="dash-session-fill" aria-hidden="true"><span style="--fill:{{ $group['percent'] }}%"></span></span>{{ $group['left'] }}</div>@endif
            </section>
        @empty
            <x-ui.empty-state title="No appointments today" illustration="calendar"><p>No office sessions or bookings are on today's calendar.</p></x-ui.empty-state>
        @endforelse
    </x-ui.card>
    <x-ui.card icon="dashboard" title="Quick actions" data-reveal>
        <nav class="dash-quick" aria-label="Quick actions">
            @foreach($home->quickActions() as $action)
                <a class="u-lift u-spot" href="{{ $action['href'] }}"><span class="dash-quick-icon" aria-hidden="true"><x-app-icon :name="$action['icon']"/></span><span class="min-w-0">{{ $action['label'] }}<small>{{ $action['note'] }}</small></span><x-app-icon name="arrow" class="dash-quick-arrow"/></a>
            @endforeach
        </nav>
    </x-ui.card>
</div>
@endsection
