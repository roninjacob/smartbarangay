{{-- Office hours, isang beses sine-set. Naka-collapse na may isang linyang summary kapag naka-save na. --}}
<section id="office-hours" class="dashboard-panel sched-card" aria-labelledby="office-hours-heading" data-office-hours>
    <div class="sched-card-summary">
        <span class="sched-card-icon" aria-hidden="true"><x-app-icon name="clock"/></span>
        <span class="sched-card-title"><h2 id="office-hours-heading" class="h5 mb-0">Office hours</h2>
            <span class="sched-card-line" data-office-summary>{{ $officeSummary ?? 'Not set yet. Residents can book once you save them.' }}</span></span>
    </div>
    @if($officeHours['saved'])
        <ul class="sched-week" aria-label="Open days">
            @foreach($weekdays as $number => $name)
                <li @class(['is-open' => $officeHours['days'][$number]['open']])><span aria-hidden="true">{{ substr($name, 0, 3) }}</span><x-app-icon :name="$officeHours['days'][$number]['open'] ? 'check' : 'minus'"/><span class="visually-hidden">{{ $name }}, {{ $officeHours['days'][$number]['open'] ? 'open' : 'closed' }}</span></li>
            @endforeach
        </ul>
        <ul class="sched-sessions" aria-label="Daily sessions">
            @foreach($officeSessions as $session)
                <li><span><b>{{ $session['name'] }}</b><small>{{ $session['time'] }}</small></span><strong>{{ $officeHours['capacity'] }} people</strong></li>
            @endforeach
        </ul>
    @endif
    <details class="sched-card-details" @if($officeForm->open()) open @endif data-office-editor>
    <summary class="sched-card-edit"><span class="sched-card-edit-open">{{ $officeHours['saved'] ? 'Edit office hours' : 'Set up office hours' }}</span><span class="sched-card-edit-close">Close</span></summary>
    <form method="POST" action="{{ route('admin.schedules.office-hours.update') }}" class="sched-card-body" autocomplete="off" data-unsaved="Office hours" data-draft="office-hours" data-impact="{{ route('admin.schedules.office-hours.impact') }}">
        @csrf @method('PUT')
        @foreach($calendarReturn as $name => $return)@if($return !== null)<input type="hidden" name="{{ $name }}" value="{{ $return }}">@endif @endforeach
        <p class="app-note mb-3">Sessions are added for the next {{ $windowDays }} days and kept up to date every night.</p>
        @if($officeForm->failed())<div class="alert alert-danger" role="alert">{{ $errors->officeHours->first() }}</div>@endif

        <fieldset class="sched-days">
            <legend class="form-label">Open days</legend>
            @foreach($weekdays as $number => $name)
                <div class="sched-day" data-office-day="{{ $number }}">
                    <div class="form-check form-switch sched-day-open">
                        <input class="form-check-input" type="checkbox" role="switch" id="day-{{ $number }}-open" name="days[{{ $number }}][open]" value="1" @checked($officeForm->checked('days.'.$number.'.open', $officeHours['days'][$number]['open']))>
                        <label class="form-check-label" for="day-{{ $number }}-open">{{ $name }}</label>
                    </div>
                    @foreach($sessionNames as $session => $label)
                        <div class="form-check sched-day-session">
                            <input class="form-check-input" type="checkbox" id="day-{{ $number }}-{{ $session }}" name="days[{{ $number }}][{{ $session }}]" value="1" @checked($officeForm->checked('days.'.$number.'.'.$session, $officeHours['days'][$number][$session]))>
                            <label class="form-check-label" for="day-{{ $number }}-{{ $session }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </fieldset>

        <div class="sched-times">
            @foreach($sessionNames as $session => $label)
                <fieldset class="sched-time">
                    <legend class="form-label">{{ $label }}</legend>
                    <div class="sched-time-inputs">
                        <label class="visually-hidden" for="{{ $session }}-start">{{ $label }} starts</label>
                        <input id="{{ $session }}-start" name="{{ $session }}_start" type="time" step="60" required value="{{ $officeForm->value($session.'_start', $officeHours['times'][$session][0]) }}" @class(['form-control', 'is-invalid' => $errors->officeHours->has($session.'_start')])>
                        <span aria-hidden="true">to</span>
                        <label class="visually-hidden" for="{{ $session }}-end">{{ $label }} ends</label>
                        <input id="{{ $session }}-end" name="{{ $session }}_end" type="time" step="60" required value="{{ $officeForm->value($session.'_end', $officeHours['times'][$session][1]) }}" @class(['form-control', 'is-invalid' => $errors->officeHours->has($session.'_end')])>
                    </div>
                </fieldset>
            @endforeach
            <div class="sched-time">
                <label for="office-capacity" class="form-label">People per session</label>
                <div><div class="ui-stepper" data-stepper>
                <button type="button" class="ui-stepper-btn" data-stepper-step="-1" aria-label="One person fewer" aria-controls="office-capacity"><x-app-icon name="minus"/></button>
                <input id="office-capacity" name="capacity" type="number" min="1" max="{{ $maxCapacity }}" step="1" required value="{{ $officeForm->value('capacity', $officeHours['capacity']) }}" @class(['form-control ui-stepper-input', 'is-invalid' => $errors->officeHours->has('capacity')])>
                <button type="button" class="ui-stepper-btn" data-stepper-step="1" aria-label="One person more" aria-controls="office-capacity"><x-app-icon name="plus"/></button>
                </div></div>
            </div>
        </div>

        <details class="sched-per-day" @if($officeForm->perDayOpen()) open @endif>
            <summary><x-app-icon name="chevron"/>Different number per day</summary>
            <div class="sched-per-day-grid">
                @foreach($weekdays as $number => $name)
                    <div><label for="day-{{ $number }}-capacity" class="form-label small">{{ substr($name, 0, 3) }}</label><input id="day-{{ $number }}-capacity" name="days[{{ $number }}][capacity]" type="number" min="1" max="{{ $maxCapacity }}" step="1" placeholder="Same" value="{{ $officeForm->value('days.'.$number.'.capacity', $officeHours['days'][$number]['capacity']) }}" @class(['form-control', 'is-invalid' => $errors->officeHours->has('days.'.$number.'.capacity')])></div>
                @endforeach
            </div>
        </details>

        <button type="submit" class="btn btn-primary mt-3" data-saving-label="Saving…">Save office hours</button>
    </form>
    </details>
</section>
