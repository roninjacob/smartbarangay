{{--
    Kailan humihinto sa pagtanggap ng booking ang session ngayong araw. Data: SameDayBookingPresenter;
    ina-update ng same-day-booking.js ang preview.
--}}
<section id="same-day-booking" class="dashboard-panel sched-card is-wide" aria-labelledby="same-day-heading" data-same-day>
    <div class="sched-card-summary">
        <span class="sched-card-icon" aria-hidden="true"><x-app-icon name="history"/></span>
        <span class="sched-card-title"><h2 id="same-day-heading" class="h5 mb-0">Same-day booking</h2>
            <span class="sched-card-line">{{ $sameDay->summary() }}</span></span>
    </div>
    <form method="POST" action="{{ route('admin.schedules.same-day-booking.update') }}" class="sched-card-body same-day" autocomplete="off" data-unsaved="Same-day booking" data-draft="same-day-booking">
        @csrf @method('PUT')
        @foreach($calendarReturn as $name => $return)
            @if($return !== null)<input type="hidden" name="{{ $name }}" value="{{ $return }}">@endif
        @endforeach
        @if($sameDay->failed)<div class="alert alert-danger mb-0" role="alert" id="same-day-error">{{ $errors->sameDay->first() }}</div>@endif
        <fieldset class="same-day-choices">
            <legend class="form-label">When should booking for today close?</legend>
            @foreach($sameDay->choices() as $choice)
                <x-ui.option-card name="same_day_rule" :value="$choice['value']" :id="'same-day-'.$choice['value']" :checked="$choice['checked']" :required="true">
                    <span class="cutoff-icon"><x-app-icon :name="match ($choice['value']) { 'session_start' => 'clock', 'before_end' => 'history', default => 'calendar' }"/></span>
                    <span class="rv-option-title">{{ $choice['label'] }}</span>
                    <span class="rv-option-text">{{ $choice['hint'] }}</span>
                </x-ui.option-card>
            @endforeach
        </fieldset>
        <div class="same-day-result">
        <div class="same-day-minutes">
            <label for="same-day-minutes" class="form-label">How many minutes before?</label>
            <div class="same-day-minutes-row">
                <div class="ui-stepper" data-stepper>
                    <button type="button" class="ui-stepper-btn" data-stepper-step="-15" aria-label="15 minutes fewer" aria-controls="same-day-minutes"><x-app-icon name="minus"/></button>
                    <input id="same-day-minutes" name="same_day_minutes" type="number" min="{{ $sameDay->minimum() }}" max="480" step="1" inputmode="numeric" value="{{ $sameDay->minutes() }}" aria-describedby="same-day-duration same-day-minimum{{ $sameDay->failed ? ' same-day-error' : '' }}" @class(['form-control ui-stepper-input', 'is-invalid' => $errors->sameDay->has('same_day_minutes')])>
                    <button type="button" class="ui-stepper-btn" data-stepper-step="15" aria-label="15 minutes more" aria-controls="same-day-minutes"><x-app-icon name="plus"/></button>
                </div>
                <span class="app-note" id="same-day-duration" data-same-day-duration>Up to 480 minutes (8 hours)</span>
            </div>
            <p class="app-note same-day-minimum" id="same-day-minimum">{{ \App\Support\SameDayBooking::MIN_BEFORE_END_NOTE }}</p>
            <div role="status"><p class="alert alert-warning same-day-warning" data-same-day-warning @if(! $sameDay->showsShortNotice()) hidden @endif>{{ \App\Support\SameDayBooking::SHORT_NOTICE_WARNING }}</p></div>
        </div>
        <div class="same-day-preview">
            <h3 class="same-day-preview-title"><x-app-icon name="clock"/>Last time residents can book for today</h3>
            <ul class="sched-sessions" aria-live="polite">
                @forelse($sameDay->preview() as $session)
                    <li data-same-day-session data-start="{{ $session['start'] }}" data-end="{{ $session['end'] }}">
                        <span><b>{{ $session['name'] }}</b><small>{{ $session['time'] }}</small></span>
                        <strong data-same-day-closes>{{ $session['closes'] }}</strong>
                    </li>
                @empty
                    <li>No sessions yet. Set up your office hours first.</li>
                @endforelse
            </ul>
            <p class="app-note mb-0">Philippine time. After closing, the session is hidden for today. Other days are not affected.</p>
        </div>
        </div>
        <div><button type="submit" class="btn btn-primary" data-saving-label="Saving…">Save same-day booking</button></div>
    </form>
</section>
