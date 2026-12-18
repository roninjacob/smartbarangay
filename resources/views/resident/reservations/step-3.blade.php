{{--
    Pumili ng araw sa calendar, tapos session. Galing sa ScheduleAvailability ang status sa pamamagitan ng
    ResidentSchedulePicker.
--}}
@php
    $month = $picker['month'];
    $dayUrl = fn (string $key) => route('resident.reservations.schedule', ['month' => $month->format('Y-m'), 'date' => $key]).'#sessions';
    $selected = $picker['selected'];
    $bookableSessions = collect($picker['sessions'])->contains('bookable', true);
    $checkedId = (string) old('schedule_id', collect($picker['sessions'])->firstWhere('chosen', true)['id'] ?? '');
@endphp
<p class="rc-info"><x-app-icon name="status"/><span>You can book up to {{ $picker['windowDays'] }} days ahead. Closed days can't be booked.</span></p>
@if($picker['todayClosed'])
    <p class="rc-today-note" data-today-closed><x-app-icon name="clock"/><span><b>Booking for today has closed.</b>
        @if($next = $picker['nextOpenDay'])
            The next available day is <a href="{{ route('resident.reservations.schedule', ['month' => substr($next['key'], 0, 7), 'date' => $next['key']]) }}#sessions">{{ $next['heading'] }}</a>.
        @endif
    </span></p>
@endif

<div class="rc-pick">
<section class="rc-calendar" aria-labelledby="rc-month-heading" data-resident-calendar>
    <div class="rc-head">
        @if($picker['previous'])
            <a class="rc-nav" href="{{ route('resident.reservations.schedule', ['month' => $picker['previous']]) }}" aria-label="Previous month">&lsaquo;<span class="rc-nav-text">Prev</span></a>
        @else
            <span class="rc-nav-spacer" aria-hidden="true"></span>
        @endif
        <h3 id="rc-month-heading" class="rc-month">{{ $month->format('F Y') }}</h3>
        @if($picker['next'])
            <a class="rc-nav" href="{{ route('resident.reservations.schedule', ['month' => $picker['next']]) }}" aria-label="Next month"><span class="rc-nav-text">Next</span>&rsaquo;</a>
        @else
            <span class="rc-nav-spacer" aria-hidden="true"></span>
        @endif
    </div>
    <ul class="rc-legend" aria-label="Legend">
        <li><x-ui.availability-badge :status="\App\Enums\AvailabilityStatus::Available"/></li>
        <li><x-ui.availability-badge :status="\App\Enums\AvailabilityStatus::FewLeft"/></li>
        <li><x-ui.availability-badge :status="\App\Enums\AvailabilityStatus::Full"/></li>
        <li><x-ui.availability-badge :status="\App\Enums\AvailabilityStatus::Closed"/></li>
        <li><span class="rc-today-key" aria-hidden="true"></span>Today</li>
    </ul>

    <div class="rc-weekdays" aria-hidden="true">@foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<span>{{ $weekday }}</span>@endforeach</div>
    <ol class="rc-grid" aria-label="{{ $month->format('F Y') }}">
        @foreach($picker['weeks'] as $week)
            @foreach($week as $cell)
                @if($cell === null)
                    <li class="rc-cell is-outside" aria-hidden="true"></li>
                @else
                    <li class="rc-cell" data-rc-day="{{ $cell['key'] }}" data-rc-status="{{ $cell['status'] }}">
                        @if($cell['bookable'])
                            <a href="{{ $dayUrl($cell['key']) }}" @class(['rc-day', 'is-'.$cell['status'], 'is-today' => $cell['today'], 'is-selected' => $cell['selected']])
                                aria-label="{{ $cell['aria'] }}" @if($cell['selected']) aria-current="date" @endif>
                                <span class="rc-num">{{ $cell['number'] }}</span><span class="rc-status">{{ $cell['label'] }}</span>
                            </a>
                        @else
                            <div @class(['rc-day', 'is-'.$cell['status'], 'is-today' => $cell['today'], 'is-selected' => $cell['selected']])>
                                <span class="rc-num" aria-hidden="true">{{ $cell['number'] }}</span><span class="rc-status" aria-hidden="true">{{ $cell['label'] }}</span>
                                @if($cell['reason'])<span class="rc-reason" aria-hidden="true">{{ $cell['reason'] }}</span>@endif
                                <span class="visually-hidden">{{ $cell['aria'] }}</span>
                            </div>
                        @endif
                    </li>
                @endif
            @endforeach
        @endforeach
    </ol>

    @if($picker['bookableDays'] !== [])
        <ul class="rc-agenda" aria-label="Open days in {{ $month->format('F Y') }}">
            @foreach($picker['bookableDays'] as $cell)
                <li><a href="{{ $dayUrl($cell['key']) }}" @class(['rc-chip', 'is-'.$cell['status'], 'is-selected' => $cell['selected']]) aria-label="{{ $cell['aria'] }}" @if($cell['selected']) aria-current="date" @endif>
                    <span class="rc-chip-date">{{ $cell['short'] }}</span><span class="rc-chip-status">{{ $cell['label'] }}</span></a></li>
            @endforeach
        </ul>
    @endif
</section>

<section id="sessions" class="rc-sessions" aria-labelledby="rc-sessions-heading" tabindex="-1" data-resident-sessions>
    @if($selected === null)
        <div class="rc-empty">
            <x-ui.illustration name="calendar" class="rc-empty-art"/>
            <h3 id="rc-sessions-heading">{{ $picker['emptyNote'] }}</h3>
            @if($picker['next'] && $picker['emptyNote'] === 'No open dates this month. Try next month.')
                <a class="btn btn-secondary" href="{{ route('resident.reservations.schedule', ['month' => $picker['next']]) }}">See {{ $month->addMonth()->format('F') }}</a>
            @endif
        </div>
        <x-ui.action-bar><a href="{{ route('resident.reservations.requirements') }}" class="btn btn-secondary"><x-app-icon name="chevron-left"/>Back</a></x-ui.action-bar>
    @else
        <h3 id="rc-sessions-heading" class="rc-sessions-heading">{{ $selected['heading'] }}</h3>
        @if($picker['sessions'] === [])
            <p class="rc-note">{{ $selected['note'] }}</p>
            <x-ui.action-bar><a href="{{ route('resident.reservations.requirements') }}" class="btn btn-secondary"><x-app-icon name="chevron-left"/>Back</a></x-ui.action-bar>
        @else
            @if(! $bookableSessions && $selected['note'])<p class="rc-note">{{ $selected['note'] }}</p>@endif
            @if($picker['sameDayNote'])
                <p class="rc-today-note" data-same-day-note><x-app-icon name="clock"/><span>{{ $picker['sameDayNote'] }}</span></p>
            @endif
            <form method="POST" action="{{ route('resident.reservations.schedule.select') }}" data-wizard-pick>
                @csrf
                <p class="rr-pick-error" id="pick-error" role="alert" hidden><x-app-icon name="info"/><span>Choose a session to continue.</span></p>
                <fieldset class="m-0 p-0 border-0"><legend class="visually-hidden">Choose a session on {{ $selected['heading'] }}</legend>
                    <div class="rc-cards">
                        @foreach($picker['sessions'] as $session)
                            <x-ui.option-card name="schedule_id" :value="$session['id']" :id="'schedule-'.$session['id']" :required="true" :disabled="! $session['bookable']"
                                :checked="$session['bookable'] && $checkedId === (string) $session['id']" :class="'rc-card is-'.$session['status']" data-rc-session="{{ $session['id'] }}" :data-pick="$session['session'] ?? $session['time']" :data-pick-note="$selected['heading']" style="--card-i: {{ $loop->index }}">
                                <svg class="rc-card-art" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                                    <circle cx="24" class="sun" cy="{{ $session['morning'] ? 30 : 20 }}" r="9"/>
                                    @if($session['morning'])<path class="ray" d="M24 14V9M12.500 18.500 9 15M35.500 18.500 39 15"/>@else<path class="ray" d="M24 6V3M34 10l2-2M38 20h3M14 10l-2-2M10 20H7"/>@endif
                                    <path class="sea" d="M4 34c5-3 8-3 13 0s9 3 14 0 8-3 13 0v7a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5Z"/>
                                </svg>
                                <span class="rv-option-title">{{ $session['session'] ?? $session['time'] }}</span>
                                @if($session['session'])<span class="rc-card-time">{{ $session['time'] }}</span>@endif
                                @if($session['specialHours'])<span class="rc-special" data-special-hours><x-app-icon name="clock"/>{{ $session['specialHours'] }}</span>@endif
                                <span class="rv-option-meta"><x-ui.availability-badge :status="\App\Enums\AvailabilityStatus::from($session['status'])" :label="$session['note']"/></span>
                                @if($session['closingSoon'])<span class="rc-closing" data-closing-soon>{{ $session['closingSoon'] }}</span>@endif
                            </x-ui.option-card>
                        @endforeach
                    </div>
                </fieldset>
                <x-ui.action-bar><p class="rr-chosen" aria-live="polite" data-pick-line hidden><x-app-icon name="check-circle"/><span data-pick-text></span></p><a href="{{ route('resident.reservations.requirements') }}" class="btn btn-secondary"><x-app-icon name="chevron-left"/>Back</a>@if($bookableSessions)<button class="btn btn-primary btn-lg" type="submit">Continue <x-app-icon name="arrow"/></button>@endif</x-ui.action-bar>
            </form>
        @endif
    @endif
</section>
</div>
