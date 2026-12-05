@extends('layouts.authenticated')
@section('dashboard')
@php
    $dayUrl = fn (string $date) => route('admin.schedules.calendar', ['month' => substr($date, 0, 7), 'date' => $date]).'#day-panel';
    $time = fn (string $value) => \Illuminate\Support\Carbon::createFromFormat('H:i:s', $value)->format('g:i A');
    $statusText = fn (array $info) => $info['label'].($info['reason'] !== null ? ' · '.$info['reason'] : '');
    $places = fn (array $info) => $info['booked'].'/'.$info['places'].' booked';
    $cellLabel = fn (array $info) => $info['date']->format('l, F j, Y').': '.$statusText($info)
        .($info['slots'] > 0 ? ', '.$info['booked'].' of '.$info['places'].' places booked, '.$info['slots'].' '.($info['slots'] === 1 ? 'slot' : 'slots') : '')
        .($info['needsAction'] > 0 ? ', '.$info['needsAction'].' need action' : '').($info['isToday'] ? ', today' : '');
    $toolErrors = collect(['generate', 'closure', 'weekly', 'openDay'])->contains(fn ($bag) => $errors->getBag($bag)->any());
@endphp
@include('admin.schedules.partials.view-switch', ['current' => 'calendar'])
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if($needsAction->isNotEmpty())
<section class="dashboard-panel admin-cal-action" aria-labelledby="needs-action-heading" data-needs-action>
    <div class="dashboard-panel-heading"><div><h2 id="needs-action-heading" class="h5 mb-0">Needs action <span class="admin-cal-count">{{ $needsAction->count() }}</span></h2><p class="panel-description">Active requests on a closed date or an inactive slot, from today on. They are kept as booked; contact these residents.</p></div></div>
    <ul class="admin-cal-action-list">
        @foreach($needsAction as $row)
            @php($reservation = $row['reservation'])
            <li data-needs-action-item="{{ $reservation->id }}">
                <div class="min-w-0"><strong class="text-break">{{ $reservation->user->name }}</strong><span class="d-block small text-break">{{ $reservation->service->name }} &middot; Request #{{ $reservation->id }}</span><span class="d-block small text-secondary">{{ $reservation->schedule->date->format('D, M j, Y') }} &middot; {{ $time($reservation->schedule->start_time) }} – {{ $time($reservation->schedule->end_time) }}</span></div>
                <span class="admin-cal-flag">{{ $row['reason'] }}</span>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.reservations.show', $reservation) }}" aria-label="Open request #{{ $reservation->id }}">Open request</a>
            </li>
        @endforeach
    </ul>
</section>
@endif

<section class="dashboard-panel admin-cal" aria-labelledby="calendar-heading" data-admin-calendar>
    <div class="admin-cal-header">
        <div><h2 id="calendar-heading" class="h4 mb-0">{{ $month->format('F Y') }}</h2><p class="app-note mb-0">Philippine dates &middot; choose a day to see its slots and bookings.</p></div>
        <nav class="admin-cal-nav" aria-label="Change month">
            @if($previousMonth)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.schedules.calendar', ['month' => $previousMonth]) }}" aria-label="Previous month">&larr; Prev</a>@endif
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.schedules.calendar') }}">Today</a>
            @if($nextMonth)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.schedules.calendar', ['month' => $nextMonth]) }}" aria-label="Next month">Next &rarr;</a>@endif
        </nav>
    </div>
    <ul class="admin-cal-legend" aria-label="Legend">
        <li><span class="admin-cal-dot is-available" aria-hidden="true"></span>Available</li>
        <li><span class="admin-cal-dot is-few_left" aria-hidden="true"></span>Few left</li>
        <li><span class="admin-cal-dot is-full" aria-hidden="true"></span>Full</li>
        <li><span class="admin-cal-dot is-closed" aria-hidden="true"></span>Closed</li>
        <li><span class="admin-cal-flag">!</span> Needs action</li>
        <li><span class="admin-cal-today-mark" aria-hidden="true"></span>Today</li>
    </ul>
    <div class="admin-cal-layout">
        <div class="admin-cal-main">
            <div class="admin-cal-weekdays" aria-hidden="true">@foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)<span>{{ $name }}</span>@endforeach</div>
            <ol class="admin-cal-grid" aria-label="{{ $month->format('F Y') }} days" data-calendar-grid>
                @foreach($weeks as $week)
                    @foreach($week as $cell)
                        @if($cell['day'] === null)
                            <li class="admin-cal-cell is-outside" aria-hidden="true" data-cal-outside="{{ $cell['date']->toDateString() }}"><span class="admin-cal-number">{{ $cell['date']->day }}</span></li>
                        @else
                            @php($info = $cell['day'])
                            <li class="admin-cal-cell" data-cal-day="{{ $info['key'] }}">
                                <a href="{{ $dayUrl($info['key']) }}" @class(['admin-cal-link', 'is-'.$info['status']->value, 'is-today' => $info['isToday'], 'is-selected' => $day && $day['key'] === $info['key']]) aria-label="{{ $cellLabel($info) }}" @if($day && $day['key'] === $info['key']) aria-current="true" @endif>
                                    <span class="admin-cal-cell-head"><span class="admin-cal-number">{{ $info['date']->day }}</span>@if($info['needsAction'] > 0)<span class="admin-cal-flag" data-cal-warning>{{ $info['needsAction'] }} need action</span>@endif</span>
                                    <span class="admin-cal-status">{{ $info['label'] }}</span>
                                    @if($info['reason'] !== null)<span class="admin-cal-meta">{{ $info['reason'] }}</span>@endif
                                    @if($info['slots'] > 0)<span class="admin-cal-meta">{{ $places($info) }}</span>@endif
                                    @if($info['slots'] > 0 && $info['reason'] === null)<span class="admin-cal-meta">{{ $info['slots'] }} {{ $info['slots'] === 1 ? 'slot' : 'slots' }}</span>@endif
                                </a>
                            </li>
                        @endif
                    @endforeach
                @endforeach
            </ol>
            @php($agenda = collect($monthDays)->filter(fn ($info) => $info['hasContent'] || $info['bookings'] > 0))
            <ol class="admin-cal-agenda" aria-label="{{ $month->format('F Y') }} days with slots, closures or bookings" data-calendar-agenda>
                @forelse($agenda as $info)
                    <li><a href="{{ $dayUrl($info['key']) }}" @class(['admin-cal-agenda-link', 'is-'.$info['status']->value, 'is-today' => $info['isToday'], 'is-selected' => $day && $day['key'] === $info['key']]) aria-label="{{ $cellLabel($info) }}">
                        <span class="admin-cal-agenda-date">{{ $info['date']->format('D, M j') }}</span>
                        <span class="admin-cal-status text-break">{{ $statusText($info) }}</span>
                        @if($info['slots'] > 0)<span class="admin-cal-meta">{{ $places($info) }} &middot; {{ $info['slots'] }} {{ $info['slots'] === 1 ? 'slot' : 'slots' }}</span>@endif
                        @if($info['needsAction'] > 0)<span class="admin-cal-flag">{{ $info['needsAction'] }} need action</span>@endif
                    </a></li>
                @empty
                    <li class="admin-cal-agenda-empty">No slots, closures or bookings this month.</li>
                @endforelse
            </ol>
        </div>

        <section id="day-panel" class="admin-cal-day" aria-labelledby="day-heading" tabindex="-1" data-day-panel>
            @if(! $day)
                <h3 id="day-heading" class="h5">No day selected</h3>
                <p class="app-note mb-0">Choose a day in the calendar to see its slots, bookings and actions.</p>
            @else
                <h3 id="day-heading" class="h5 mb-1">{{ $day['date']->format('l, F j, Y') }}</h3>
                <p class="mb-2"><span @class(['admin-cal-pill', 'is-'.$day['status']->value])>{{ $day['label'] }}</span>@if($day['isToday']) <span class="admin-cal-pill">Today</span>@endif</p>
                @if($day['closure'])
                    <p class="mb-2 text-break" data-day-closure><strong>Closed:</strong> {{ $day['closure']->reason }}<span class="d-block small text-secondary">{{ $day['closure']->isWeekly() ? 'Weekly closure' : 'Date closure' }}: {{ $day['closure']->label() }}</span></p>
                @endif
                <p class="app-note mb-3">{{ $day['slots'] }} active {{ $day['slots'] === 1 ? 'slot' : 'slots' }}@if($day['inactiveSlots'] > 0), {{ $day['inactiveSlots'] }} inactive @endif &middot; {{ $day['booked'] }} of {{ $day['places'] }} places booked @if($day['needsAction'] > 0)&middot; <span class="admin-cal-flag">{{ $day['needsAction'] }} need action</span>@endif</p>

                @if($day['isPast'])
                    <p class="admin-cal-note" data-day-readonly>Past days are view-only. Bookings stay in their records.</p>
                @else
                    <div class="admin-cal-actions" data-day-actions>
                        @if($day['closure'])
                            @if(! $day['closure']->isWeekly() && $day['closure']->start_date->isSameDay($day['date']) && $day['closure']->end_date?->isSameDay($day['date']))
                                <form method="POST" action="{{ route('admin.schedules.closures.destroy', $day['closure']) }}" data-service-submit data-day-reopen>@csrf @method('DELETE')<input type="hidden" name="calendar_date" value="{{ $day['key'] }}"><button type="submit" class="btn btn-outline-primary" data-saving-label="Reopening…">Reopen this day</button></form>
                            @elseif($day['closure']->isWeekly())
                                <form method="POST" action="{{ route('admin.schedules.open-days.store') }}" data-service-submit data-day-open>@csrf<input type="hidden" name="date" value="{{ $day['key'] }}"><input type="hidden" name="calendar_date" value="{{ $day['key'] }}"><button type="submit" class="btn btn-outline-primary" data-saving-label="Opening…">Open this day</button><span class="d-block small text-secondary mt-1">Adds an open day; the weekly closure stays for other dates.</span></form>
                            @else
                                <p class="admin-cal-note mb-0" data-day-range>Closed by the range {{ $day['closure']->label() }}. Ranges are not split here; change or remove the range in <a href="{{ route('admin.schedules.calendar', ['month' => $month->format('Y-m'), 'date' => $day['key'], 'tools' => 'open']) }}#calendar-tools">Calendar tools</a>.</p>
                            @endif
                        @else
                            <form method="POST" action="{{ route('admin.schedules.closures.store') }}" class="admin-cal-form" data-service-submit data-day-close>
                                @csrf<input type="hidden" name="type" value="dates"><input type="hidden" name="start_date" value="{{ $day['key'] }}"><input type="hidden" name="day_panel" value="1"><input type="hidden" name="calendar_date" value="{{ $day['key'] }}">
                                <h4 class="h6 mb-2">Close this day</h4>
                                @if($errors->closeDay->any())<div class="alert alert-danger py-2" role="alert">{{ $errors->closeDay->first() }}</div>@endif
                                <label for="close-day-reason" class="form-label">Reason residents will see</label>
                                <input id="close-day-reason" name="reason" type="text" maxlength="255" required value="{{ $errors->closeDay->any() && is_string(old('reason')) ? old('reason') : '' }}" @class(['form-control', 'is-invalid' => $errors->closeDay->has('reason')])>
                                <p class="small mt-2 mb-2" data-day-kept>{{ $day['bookings'] > 0 ? $day['bookings'].' active '.($day['bookings'] === 1 ? 'booking' : 'bookings').' will be kept; contact these residents.' : 'No active bookings on this day.' }}</p>
                                <button type="submit" class="btn btn-outline-danger" data-saving-label="Closing…">Close this day</button>
                            </form>
                            <form method="POST" action="{{ route('admin.schedules.generate') }}" class="admin-cal-form" data-service-submit data-day-generate>
                                @csrf<input type="hidden" name="start_date" value="{{ $day['key'] }}"><input type="hidden" name="end_date" value="{{ $day['key'] }}"><input type="hidden" name="weekdays[]" value="{{ $day['date']->dayOfWeek }}"><input type="hidden" name="day_panel" value="1"><input type="hidden" name="calendar_date" value="{{ $day['key'] }}">
                                <h4 class="h6 mb-2">Add slots for this day</h4>
                                @if($errors->daySlots->any())<div class="alert alert-danger py-2" role="alert">{{ $errors->daySlots->first() }}</div>@endif
                                @php($oldSlot = fn (string $key, $default = '') => $errors->daySlots->any() && is_scalar(old($key)) ? old($key) : $default)
                                <div class="row g-2">
                                    <div class="col-6"><label for="day-start-time" class="form-label">First slot starts</label><input id="day-start-time" name="start_time" type="time" step="60" required value="{{ $oldSlot('start_time') }}" @class(['form-control', 'is-invalid' => $errors->daySlots->has('start_time')])></div>
                                    <div class="col-6"><label for="day-end-time" class="form-label">Last slot ends</label><input id="day-end-time" name="end_time" type="time" step="60" required value="{{ $oldSlot('end_time') }}" @class(['form-control', 'is-invalid' => $errors->daySlots->has('end_time')])></div>
                                    <div class="col-6"><label for="day-length" class="form-label">Slot length</label><select id="day-length" name="slot_minutes" class="form-select" required>@foreach($slotLengths as $minutes)<option value="{{ $minutes }}" @selected((string) $oldSlot('slot_minutes', '30') === (string) $minutes)>{{ $minutes }} min</option>@endforeach</select></div>
                                    <div class="col-6"><label for="day-capacity" class="form-label">Capacity</label><input id="day-capacity" name="capacity" type="number" min="1" max="500" step="1" required value="{{ $oldSlot('capacity') }}" @class(['form-control', 'is-invalid' => $errors->daySlots->has('capacity')])></div>
                                </div>
                                <button type="submit" class="btn btn-primary mt-2" data-saving-label="Adding…">Add slots</button>
                            </form>
                        @endif
                    </div>
                @endif

                <h4 class="h6 mt-3 mb-2">Slots</h4>
                @forelse($daySlots as $row)
                    @php($slot = $row['schedule'])
                    <article class="admin-cal-slot" aria-label="Slot {{ $time($slot->start_time) }} to {{ $time($slot->end_time) }}" data-day-slot="{{ $slot->id }}">
                        <div class="admin-cal-slot-head">
                            <strong>{{ $time($slot->start_time) }} – {{ $time($slot->end_time) }}</strong>
                            <span @class(['service-status', 'is-active' => $slot->is_active])>{{ $slot->is_active ? 'Active' : 'Inactive' }}</span>
                        </div>
                        <p class="small mb-2">Capacity {{ $slot->capacity }} &middot; {{ $row['booked']->count() }} booked &middot; {{ $row['remaining'] }} remaining</p>
                        @unless($day['isPast'])
                            <div class="admin-cal-slot-actions">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.schedules.edit', ['schedule' => $slot, 'return_filters' => ['calendar' => $day['key']]]) }}" aria-label="Edit slot {{ $time($slot->start_time) }}">Edit</a>
                                @if($slot->is_active || ! $row['started'])
                                    <form method="POST" action="{{ route('admin.schedules.status', $slot) }}" data-service-submit>@csrf @method('PATCH')<input type="hidden" name="return_filters[calendar]" value="{{ $day['key'] }}"><input type="hidden" name="is_active" value="{{ $slot->is_active ? '0' : '1' }}">@if($slot->is_active && $row['booked']->isNotEmpty())<div class="form-check mb-1"><input class="form-check-input" type="checkbox" id="day-confirm-{{ $slot->id }}" name="confirm_deactivate" value="1" required><label class="form-check-label small" for="day-confirm-{{ $slot->id }}">Keep {{ $row['booked']->count() }} active {{ $row['booked']->count() === 1 ? 'booking' : 'bookings' }} and deactivate</label></div>@endif<button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="{{ $slot->is_active ? 'Deactivate' : 'Activate' }} slot {{ $time($slot->start_time) }}">{{ $slot->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                @endif
                            </div>
                        @endunless
                        @if($row['booked']->isNotEmpty())
                            <ul class="admin-cal-bookings" aria-label="Booked residents">
                                @foreach($row['booked'] as $reservation)
                                    <li data-booking="{{ $reservation->id }}"><a href="{{ route('admin.reservations.show', $reservation) }}" class="text-break"><strong>{{ $reservation->user->name }}</strong></a><span class="small text-break">{{ $reservation->service->name }} &middot; #{{ $reservation->id }}</span><x-reservation-status :status="$reservation->status"/></li>
                                @endforeach
                            </ul>
                        @else
                            <p class="small text-secondary mb-0">No active bookings.</p>
                        @endif
                        @if($row['other']->isNotEmpty())
                            <details class="admin-cal-other" data-other-requests><summary>Other requests ({{ $row['other']->count() }})</summary>
                                <ul class="list-unstyled mb-0 mt-1">@foreach($row['other'] as $reservation)<li class="small"><a href="{{ route('admin.reservations.show', $reservation) }}">#{{ $reservation->id }}</a> {{ $reservation->user->name }} &middot; {{ $reservation->status->label() }}</li>@endforeach</ul>
                            </details>
                        @endif
                    </article>
                @empty
                    <p class="app-note mb-0">No slots on this day.</p>
                @endforelse
            @endif
        </section>
    </div>
</section>

<details id="calendar-tools" class="dashboard-panel admin-cal-tools" @if($toolErrors || $toolsOpen) open @endif>
    <summary>Calendar tools <span class="app-note">generate slots, close dates, weekly closures, open days</span></summary>
    <div class="admin-cal-tools-body">@include('admin.schedules.partials.calendar-tools')</div>
</details>
@endsection
