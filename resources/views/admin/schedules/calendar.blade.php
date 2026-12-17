@extends('layouts.authenticated')
@section('dashboard')
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<x-ui.page-hero heading-id="schedules-heading" eyebrow="Daily work" icon="calendar" title="Plan the days the office serves residents" art="schedule"
    text="Open or close days, set how many people each session takes, and see who is coming.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="#office-hours"><x-app-icon name="clock"/>Office hours</a>
        <a class="btn btn-secondary" href="#same-day-booking"><x-app-icon name="history"/>Same-day booking</a>
        <a class="btn btn-secondary" href="#closed-days"><x-app-icon name="ban"/>Holidays and closed days</a>
    </x-slot:actions>
</x-ui.page-hero>

<section class="ui-stats" aria-label="{{ $month->format('F Y') }} at a glance" data-reveal-group>
    @foreach($cal->monthStats() as $stat)
        <x-ui.stat compact :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :note="$stat['note']" :class="'tone-'.$stat['tone']" data-reveal/>
    @endforeach
</section>

@if($needsAction->isNotEmpty())
<section class="dashboard-panel admin-cal-action" aria-labelledby="needs-action-heading" data-needs-action data-reveal>
    <div class="dashboard-panel-heading"><div><h2 id="needs-action-heading" class="h5 mb-0">Needs action <span class="admin-cal-count">{{ $needsAction->count() }}</span></h2><p class="panel-description">Active requests on a closed date or an inactive slot, from today on. They are kept as booked; contact these residents.</p></div></div>
    <ul class="admin-cal-action-list">
        @foreach($needsAction as $row)
            <li data-needs-action-item="{{ $row['reservation']->id }}">
                <div class="min-w-0"><strong class="text-break">{{ $row['reservation']->submitted_name }}</strong><span class="d-block small text-break">{{ $row['reservation']->service->name }} &middot; Request #{{ $row['reservation']->id }}</span><span class="d-block small text-secondary">{{ $row['reservation']->schedule->date->format('D, M j, Y') }} &middot; {{ $cal->slotLabel($row['reservation']->schedule) }}</span></div>
                <span class="admin-cal-flag">{{ $row['reason'] }}</span>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.reservations.show', $row['reservation']) }}" aria-label="Open request #{{ $row['reservation']->id }}">Open request</a>
            </li>
        @endforeach
    </ul>
</section>
@endif

<div class="sched-board">
<section class="dashboard-panel admin-cal" aria-labelledby="calendar-heading" data-admin-calendar>
    <div class="admin-cal-header">
        <div><h2 id="calendar-heading" class="h4 mb-0">{{ $month->format('F Y') }}</h2><p class="app-note mb-0">Choose a day to see its sessions and bookings. <a href="{{ route('admin.schedules.index') }}" class="admin-cal-advanced" data-all-sessions>All sessions (advanced)</a></p></div>
        <nav class="admin-cal-nav" aria-label="Change month">
            @if($previousMonth)<a class="admin-cal-step" href="{{ route('admin.schedules.calendar', ['month' => $previousMonth]) }}" aria-label="Previous month"><x-app-icon name="chevron-left"/></a>@endif
            <a class="admin-cal-step" href="{{ route('admin.schedules.calendar') }}">Today</a>
            @if($nextMonth)<a class="admin-cal-step" href="{{ route('admin.schedules.calendar', ['month' => $nextMonth]) }}" aria-label="Next month"><x-app-icon name="chevron"/></a>@endif
        </nav>
    </div>
    <ul class="admin-cal-legend" aria-label="Legend">
        <li><span class="admin-cal-dot is-available" aria-hidden="true"></span>Available</li>
        <li><span class="admin-cal-dot is-few_left" aria-hidden="true"></span>Few left</li>
        <li><span class="admin-cal-dot is-full" aria-hidden="true"></span>Full</li>
        <li><span class="admin-cal-dot is-closed" aria-hidden="true"></span>Closed</li>
        <li><span class="admin-cal-flag" aria-hidden="true">!</span>Needs action</li>
        <li><span class="admin-cal-lock" aria-hidden="true"><x-app-icon name="lock"/></span>Keeps old times</li>
        <li><span class="admin-cal-today-mark" aria-hidden="true"></span>Today</li>
    </ul>
    <div class="admin-cal-weekdays" aria-hidden="true">@foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)<span>{{ $name }}</span>@endforeach</div>
    <ol class="admin-cal-grid" aria-label="{{ $month->format('F Y') }} days" data-calendar-grid>
        @foreach($weeks as $week)
            @foreach($week as $cell)
                @if($cell['day'] === null)
                    <li class="admin-cal-cell is-outside" style="--cal-i: {{ $loop->index + $loop->parent->index }}" aria-hidden="true" data-cal-outside="{{ $cell['date']->toDateString() }}"><span class="admin-cal-number">{{ $cell['date']->day }}</span></li>
                @else
                    <li class="admin-cal-cell" style="--cal-i: {{ $loop->index + $loop->parent->index }}" data-cal-day="{{ $cell['day']['key'] }}">
                        <a href="{{ $cal->dayUrl($cell['day']['key']) }}" @class(['admin-cal-link', 'u-spot', 'is-'.$cell['day']['status']->value, 'is-today' => $cell['day']['isToday'], 'is-selected' => $day && $day['key'] === $cell['day']['key']]) aria-label="{{ $cal->cellLabel($cell['day']) }}" @if($day && $day['key'] === $cell['day']['key']) aria-current="true" @endif>
                            <span class="admin-cal-cell-head"><span class="admin-cal-number">{{ $cell['day']['date']->day }}</span>@if($note = $cal->lockNote($cell['day']))<span class="admin-cal-lock" title="{{ $note }}" data-cal-lock><x-app-icon name="lock"/></span>@endif @if($cell['day']['needsAction'] > 0)<span class="admin-cal-flag" data-cal-warning>{{ $cell['day']['needsAction'] }} need action</span>@endif</span>
                            @unless($cell['day']['isPast'])<span class="admin-cal-status">{{ $cell['day']['label'] }}</span>@endunless
                            @if($cell['day']['reason'] !== null)<span class="admin-cal-meta">{{ $cell['day']['reason'] }}</span>@endif
                            @if($cell['day']['slots'] > 0)<span class="admin-cal-meta">{{ $cal->places($cell['day']) }}</span>@endif
                            @if($cell['day']['slots'] > 0)<span class="admin-cal-fill" aria-hidden="true"><span style="width: {{ $cal->fill($cell['day']) }}%"></span></span>@endif
                        </a>
                    </li>
                @endif
            @endforeach
        @endforeach
    </ol>
    <ol class="admin-cal-agenda" aria-label="{{ $month->format('F Y') }} days with sessions, closures or bookings" data-calendar-agenda>
        @forelse($cal->agenda() as $info)
            <li><a href="{{ $cal->dayUrl($info['key']) }}" @class(['admin-cal-agenda-link', 'is-'.$info['status']->value, 'is-today' => $info['isToday'], 'is-selected' => $day && $day['key'] === $info['key']]) aria-label="{{ $cal->cellLabel($info) }}">
                <span class="admin-cal-agenda-date">{{ $info['date']->format('D, M j') }}</span>
                <span class="admin-cal-status text-break">{{ $cal->statusText($info) }}</span>
                @if($info['slots'] > 0)<span class="admin-cal-meta">{{ $cal->places($info) }} &middot; {{ $cal->sessionCount($info['slots']) }}</span>@endif
                @if($note = $cal->lockNote($info))<span class="admin-cal-lock" title="{{ $note }}"><x-app-icon name="lock"/></span>@endif
                @if($info['needsAction'] > 0)<span class="admin-cal-flag">{{ $info['needsAction'] }} need action</span>@endif
            </a></li>
        @empty
            <li class="admin-cal-agenda-empty">No sessions, closures or bookings this month.</li>
        @endforelse
    </ol>
</section>

<section id="day-panel" class="dashboard-panel admin-cal-day" aria-labelledby="day-heading" tabindex="-1" data-day-panel>
    @if(! $day)
        <h3 id="day-heading" class="h5">No day selected</h3>
        <p class="app-note mb-0">Choose a day in the calendar to see its sessions, bookings and actions.</p>
    @else
        <div class="admin-cal-day-head">
            <div class="min-w-0">
                <h3 id="day-heading" class="h5 mb-1">{{ $day['date']->format('l, F j, Y') }}</h3>
                <p class="mb-0"><span @class(['admin-cal-pill', 'is-'.$day['status']->value])>{{ $day['label'] }}</span>@if($day['isToday']) <span class="admin-cal-pill">Today</span>@endif</p>
            </div>
            @if($day['slots'] > 0)<span class="admin-cal-ring is-{{ $day['status']->value }}" style="--fill: {{ $cal->fill($day) }}" aria-hidden="true"><b>{{ $cal->fill($day) }}%</b></span>@endif
        </div>
        @if($day['closure'])
            <p class="mb-2 text-break" data-day-closure><strong>Closed:</strong> {{ $day['closure']->reason }}<span class="d-block small text-secondary">{{ $day['closure']->isWeekly() ? 'Weekly closure' : 'Date closure' }}: {{ $day['closure']->label() }}</span></p>
        @endif
        <p class="app-note mb-3">@if($day['slots'] + $day['inactiveSlots'] === 0)No sessions yet.@else{{ $day['slots'] }} {{ $day['slots'] === 1 ? 'session' : 'sessions' }} on @if($day['inactiveSlots'] > 0)({{ $day['inactiveSlots'] }} off) @endif &middot; {{ $day['booked'] }} of {{ $day['places'] }} places booked @if($day['needsAction'] > 0)&middot; <span class="admin-cal-flag">{{ $day['needsAction'] }} need action</span>@endif @endif</p>

        @if($note = $cal->lockNote($day))<p class="admin-cal-kept" data-day-kept-times><x-app-icon name="lock"/><span>{{ $note }}</span></p>@endif

        @if($day['isPast'])
            <p class="admin-cal-note" data-day-readonly>Past days are view-only. Bookings stay in their records.</p>
        @else
            <div class="admin-cal-actions" data-day-actions>
                @if($day['closure'])
                    @if(! $day['closure']->isWeekly() && $day['closure']->start_date->isSameDay($day['date']) && $day['closure']->end_date?->isSameDay($day['date']))
                        <form method="POST" action="{{ route('admin.schedules.closures.destroy', $day['closure']) }}" data-day-reopen>@csrf @method('DELETE')<input type="hidden" name="calendar_date" value="{{ $day['key'] }}"><button type="submit" class="btn btn-outline-primary" data-saving-label="Reopening…">Reopen this day</button></form>
                    @elseif($day['closure']->isWeekly())
                        <form method="POST" action="{{ route('admin.schedules.open-days.store') }}" data-day-open>@csrf<input type="hidden" name="date" value="{{ $day['key'] }}"><input type="hidden" name="calendar_date" value="{{ $day['key'] }}"><button type="submit" class="btn btn-outline-primary" data-saving-label="Opening…">Open this day</button><span class="d-block small text-secondary mt-1">Adds an open day; the weekly closure stays for other dates.</span></form>
                    @else
                        <p class="admin-cal-note mb-0" data-day-range>Closed by the range {{ $day['closure']->label() }}. Ranges are not split here; remove the range in <a href="#closed-days">Holidays and closed days</a>.</p>
                    @endif
                @else
                    {{-- The reason opens under the button; the shared confirm dialog asks once more before the day closes. --}}
                    <details class="admin-cal-expand" data-day-close-toggle @if($errors->closeDay->any()) open @endif>
                        <summary class="btn btn-sm btn-secondary"><x-app-icon name="ban"/>Close this day</summary>
                        <form method="POST" action="{{ route('admin.schedules.closures.store') }}" class="admin-cal-form" data-day-close
                            data-confirm="Close {{ $day['date']->format('l, F j') }}?" data-confirm-detail="{{ $day['bookings'] > 0 ? $day['bookings'].' active '.($day['bookings'] === 1 ? 'booking' : 'bookings').' will be kept; contact these residents. ' : '' }}Residents cannot book this day while it is closed." data-confirm-action="Close this day">
                            @csrf<input type="hidden" name="type" value="dates"><input type="hidden" name="start_date" value="{{ $day['key'] }}"><input type="hidden" name="day_panel" value="1"><input type="hidden" name="calendar_date" value="{{ $day['key'] }}">
                            @if($errors->closeDay->any())<div class="alert alert-danger py-2" role="alert">{{ $errors->closeDay->first() }}</div>@endif
                            <label for="close-day-reason" class="form-label">Reason residents will see</label>
                            <input id="close-day-reason" name="reason" type="text" maxlength="255" required value="{{ $errors->closeDay->any() && is_string(old('reason')) ? old('reason') : '' }}" @class(['form-control', 'is-invalid' => $errors->closeDay->has('reason')])>
                            <p class="small mt-2 mb-2" data-day-kept>{{ $day['bookings'] > 0 ? $day['bookings'].' active '.($day['bookings'] === 1 ? 'booking' : 'bookings').' will be kept; contact these residents.' : 'No active bookings on this day.' }}</p>
                            <button type="submit" class="btn btn-sm btn-danger" data-saving-label="Closing…">Close this day</button>
                        </form>
                    </details>
                    @if($daySlots === [] && ! $officeDay)
                        <form method="POST" action="{{ route('admin.schedules.days.sessions', $day['key']) }}" class="admin-cal-form" data-day-open-sessions>
                            @csrf
                            <h4 class="h6 mb-2">Open this day</h4>
                            @if($errors->openSessions->any())<div class="alert alert-danger py-2" role="alert">{{ $errors->openSessions->first() }}</div>@endif
                            @if($officeHours['saved'])
                                <div class="admin-cal-choices">
                                    @foreach($openChoices as $session => $choice)
                                        <div class="form-check"><input class="form-check-input" type="checkbox" name="sessions[]" value="{{ $session }}" id="open-{{ $session }}" @checked(! $errors->openSessions->any() || in_array($session, (array) old('sessions', []), true))><label class="form-check-label" for="open-{{ $session }}">{{ $choice }}</label></div>
                                    @endforeach
                                </div>
                                <p class="small text-secondary mt-1 mb-2">{{ $officeHours['capacity'] }} people per session, from your office hours.</p>
                                <button type="submit" class="btn btn-primary" data-saving-label="Opening…">Open this day</button>
                            @else
                                <p class="small mb-0">Save your <a href="#office-hours">office hours</a> first.</p>
                            @endif
                        </form>
                    @endif
                @endif
            </div>
        @endif

        @if($daySlots !== [] && ! $day['isPast'])
            <form method="POST" action="{{ route('admin.schedules.days.capacity', $day['key']) }}" class="admin-cal-form mt-3" data-day-capacity>
                @csrf @method('PATCH')
                <h4 class="admin-cal-form-title">Change capacity for this day</h4>
                @if($errors->dayCapacity->any())<div class="alert alert-danger py-2" role="alert">{{ $errors->dayCapacity->first() }}</div>@endif
                <div class="admin-cal-capacity">
                    @foreach($daySlots as $row)
                        <div class="admin-cal-capacity-row"><label for="capacity-{{ $row['schedule']->id }}" class="form-label">{{ $row['schedule']->sessionName() ?? $row['schedule']->timeRange() }}</label><div class="ui-stepper" data-stepper><button type="button" class="ui-stepper-btn" data-stepper-step="-1" aria-label="One place fewer, {{ $row['schedule']->sessionName() ?? $row['schedule']->timeRange() }}" aria-controls="capacity-{{ $row['schedule']->id }}"><x-app-icon name="minus"/></button><input id="capacity-{{ $row['schedule']->id }}" name="capacities[{{ $row['schedule']->id }}]" type="number" min="{{ max(1, $row['booked']->count()) }}" max="4294967295" step="1" required value="{{ $errors->dayCapacity->any() && is_scalar(old('capacities.'.$row['schedule']->id)) ? old('capacities.'.$row['schedule']->id) : $row['schedule']->capacity }}" @class(['form-control ui-stepper-input', 'is-invalid' => $errors->dayCapacity->has('capacities.'.$row['schedule']->id)])><button type="button" class="ui-stepper-btn" data-stepper-step="1" aria-label="One place more, {{ $row['schedule']->sessionName() ?? $row['schedule']->timeRange() }}" aria-controls="capacity-{{ $row['schedule']->id }}"><x-app-icon name="plus"/></button></div>@if($row['booked']->isNotEmpty())<span class="form-text">At least {{ $row['booked']->count() }} (booked)</span>@endif</div>
                    @endforeach
                </div>
                <button type="submit" class="btn btn-sm btn-primary" data-saving-label="Saving…">Save capacity</button>
            </form>
        @endif

        <h4 class="h6 mt-3 mb-2">Sessions</h4>
        <div class="admin-cal-slots">
        @forelse($daySlots as $row)
            <article class="admin-cal-slot" aria-label="{{ $cal->slotLabel($row['schedule']) }}" data-day-slot="{{ $row['schedule']->id }}">
                <div class="admin-cal-slot-head">
                    <div class="min-w-0"><strong>{{ $cal->slotLabel($row['schedule']) }}</strong>@if($special = $cal->specialHours($row['schedule']))<p class="admin-cal-slot-special" data-special-hours><x-app-icon name="clock"/>{{ $special }}</p>@endif</div>
                    <x-ui.badge :tone="$row['schedule']->is_active ? 'ok' : 'neutral'" :icon="$row['schedule']->is_active ? 'check' : 'ban'">{{ $row['schedule']->is_active ? 'On' : 'Off' }}</x-ui.badge>
                </div>
                <p class="admin-cal-slot-count">{{ $row['booked']->count() }}/{{ $row['schedule']->capacity }} booked &middot; {{ $row['remaining'] }} left</p>
                <span class="admin-cal-fill" aria-hidden="true"><span style="width: {{ $cal->slotFill($row) }}%"></span></span>
                @unless($day['isPast'])
                    <div class="admin-cal-slot-actions">
                        @if($row['schedule']->is_active || ! $row['started'])
                            @php($withBookings = $row['schedule']->is_active && $row['booked']->isNotEmpty())
                            <form method="POST" action="{{ route('admin.schedules.status', $row['schedule']) }}"
                                @if($withBookings) data-confirm="Turn off {{ $cal->slotLabel($row['schedule']) }}?" data-confirm-detail="Keep {{ $row['booked']->count() }} active {{ $row['booked']->count() === 1 ? 'booking' : 'bookings' }} and turn off this session. No new bookings are taken; contact these residents." data-confirm-action="Turn off" @endif>
                                @csrf @method('PATCH')<input type="hidden" name="return_filters[calendar]" value="{{ $day['key'] }}"><input type="hidden" name="is_active" value="{{ $row['schedule']->is_active ? '0' : '1' }}">
                                {{-- The server requires this confirmation when bookings exist; the confirm dialog fills it in. --}}
                                @if($withBookings)<input type="hidden" name="confirm_deactivate" value="" data-confirm-value="1"><noscript><div class="form-check mb-1"><input class="form-check-input" type="checkbox" id="day-confirm-{{ $row['schedule']->id }}" name="confirm_deactivate" value="1" required><label class="form-check-label small" for="day-confirm-{{ $row['schedule']->id }}">Keep {{ $row['booked']->count() }} active {{ $row['booked']->count() === 1 ? 'booking' : 'bookings' }} and turn off</label></div></noscript>@endif
                                <button type="submit" class="btn btn-sm btn-secondary" aria-label="Turn {{ $row['schedule']->is_active ? 'off' : 'on' }} {{ $cal->slotLabel($row['schedule']) }}">{{ $row['schedule']->is_active ? 'Turn off' : 'Turn on' }}</button>
                            </form>
                        @endif
                    </div>
                @endunless
                @if($row['booked']->isNotEmpty())
                    <ul class="admin-cal-bookings" aria-label="Booked residents">
                        @foreach($row['booked'] as $reservation)
                            <li data-booking="{{ $reservation->id }}"><a href="{{ route('admin.reservations.show', $reservation) }}" class="text-break"><strong>{{ $reservation->submitted_name }}</strong></a><span class="small text-break">{{ $reservation->service->name }} &middot; #{{ $reservation->id }}</span><x-ui.status-badge :status="$reservation->status"/></li>
                        @endforeach
                    </ul>
                @else
                    <x-ui.nothing icon="users">No active bookings.</x-ui.nothing>
                @endif
                @if($row['other']->isNotEmpty())
                    <details class="admin-cal-other" data-other-requests><summary>Other requests ({{ $row['other']->count() }})</summary>
                        <ul class="list-unstyled mb-0 mt-1">@foreach($row['other'] as $reservation)<li class="small"><a href="{{ route('admin.reservations.show', $reservation) }}">#{{ $reservation->id }}</a> {{ $reservation->submitted_name }} &middot; {{ $reservation->status->label() }}</li>@endforeach</ul>
                    </details>
                @endif
            </article>
        @empty
            <x-ui.nothing icon="clock">No sessions on this day.</x-ui.nothing>
        @endforelse
        </div>
    @endif
</section>
</div>

<section class="sched-settings" aria-labelledby="schedule-settings-heading">
    <div class="sched-settings-head">
        <h2 id="schedule-settings-heading" class="ui-section-title">Booking settings</h2>
        <p class="app-note mb-0">These apply to every day. To change only one day, choose it in the calendar.</p>
    </div>
    <div class="sched-cards">
        @include('admin.schedules.partials.office-hours')
        @include('admin.schedules.partials.closed-days')
        @include('admin.schedules.partials.same-day-booking')
    </div>
</section>
@endsection
