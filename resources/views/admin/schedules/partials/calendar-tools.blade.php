{{-- Prompt 03: slot generation, closures and open days. Each form keeps its own errors (error bags). Shared by the list and calendar pages. --}}
@php
    $old = fn (string $form, string $key, $default = '') => $errors->getBag($form)->any() && is_scalar(old($key)) ? old($key) : $default;
    $oldDays = fn (string $form) => $errors->getBag($form)->any() && is_array(old('weekdays')) ? array_map('intval', array_filter(old('weekdays'), 'is_scalar')) : [];
@endphp
<section class="mt-4" aria-labelledby="calendar-tools-heading" data-calendar-tools>
    <h2 id="calendar-tools-heading" class="h5 mb-1">Slots and office closures</h2>
    <p class="app-note mb-3">Philippine dates and times. Closing a date never cancels or changes existing requests; residents simply cannot book new slots on it.</p>
    <div class="row g-4">
        <div class="col-xl-6"><section class="dashboard-panel service-form-panel h-100" aria-labelledby="generate-heading" data-generate-form>
            <div class="dashboard-panel-heading"><div><h3 id="generate-heading" class="h5 mb-0">Generate slots</h3><p class="panel-description">Create many slots at once (up to {{ $maxGenerateDays }} days). Closed dates, slots that already exist and times that already started are skipped.</p></div></div>
            <form method="POST" action="{{ route('admin.schedules.generate') }}" class="service-form" data-service-submit>
                @csrf
                @include('admin.schedules.partials.calendar-return')
                @if($errors->generate->any())<div class="alert alert-danger" role="alert">{{ $errors->generate->first() }}</div>@endif
                <div class="row g-3">
                    <div class="col-sm-6"><label for="generate-start-date" class="form-label">From date</label><input id="generate-start-date" name="start_date" type="date" min="{{ $today }}" value="{{ $old('generate', 'start_date') }}" @class(['form-control', 'is-invalid' => $errors->generate->has('start_date')]) required></div>
                    <div class="col-sm-6"><label for="generate-end-date" class="form-label">Through date</label><input id="generate-end-date" name="end_date" type="date" min="{{ $today }}" value="{{ $old('generate', 'end_date') }}" @class(['form-control', 'is-invalid' => $errors->generate->has('end_date')]) required></div>
                    <div class="col-12"><fieldset><legend class="form-label fs-6">Weekdays</legend>
                        @foreach($weekdays as $number => $name)
                            <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="generate-day-{{ $number }}" name="weekdays[]" value="{{ $number }}" @checked(in_array($number, $oldDays('generate'), true))><label class="form-check-label" for="generate-day-{{ $number }}">{{ substr($name, 0, 3) }}</label></div>
                        @endforeach
                    </fieldset></div>
                    <div class="col-sm-6"><label for="generate-start-time" class="form-label">First slot starts</label><input id="generate-start-time" name="start_time" type="time" step="60" value="{{ $old('generate', 'start_time') }}" @class(['form-control', 'is-invalid' => $errors->generate->has('start_time')]) required></div>
                    <div class="col-sm-6"><label for="generate-end-time" class="form-label">Last slot ends</label><input id="generate-end-time" name="end_time" type="time" step="60" value="{{ $old('generate', 'end_time') }}" @class(['form-control', 'is-invalid' => $errors->generate->has('end_time')]) required></div>
                    <div class="col-sm-6"><label for="generate-length" class="form-label">Slot length</label><select id="generate-length" name="slot_minutes" @class(['form-select', 'is-invalid' => $errors->generate->has('slot_minutes')]) required>
                        @foreach($slotLengths as $minutes)<option value="{{ $minutes }}" @selected((string) $old('generate', 'slot_minutes', '30') === (string) $minutes)>{{ $minutes }} minutes</option>@endforeach
                    </select></div>
                    <div class="col-sm-6"><label for="generate-capacity" class="form-label">Capacity per slot</label><input id="generate-capacity" name="capacity" type="number" min="1" max="500" step="1" value="{{ $old('generate', 'capacity') }}" @class(['form-control', 'is-invalid' => $errors->generate->has('capacity')]) required></div>
                </div>
                <div class="service-form-actions mt-3"><button type="submit" class="btn btn-primary" data-saving-label="Generating…">Generate slots</button></div>
            </form>
        </section></div>

        <div class="col-xl-6"><section class="dashboard-panel service-form-panel h-100" aria-labelledby="closure-heading" data-closure-form>
            <div class="dashboard-panel-heading"><div><h3 id="closure-heading" class="h5 mb-0">Close dates</h3><p class="panel-description">One day or a range of up to 366 days, for example a holiday. Leave the end date empty to close one day.</p></div></div>
            <form method="POST" action="{{ route('admin.schedules.closures.store') }}" class="service-form" data-service-submit>
                @csrf
                @include('admin.schedules.partials.calendar-return')
                <input type="hidden" name="type" value="dates">
                @if($errors->closure->any())<div class="alert alert-danger" role="alert">{{ $errors->closure->first() }}</div>@endif
                <div class="row g-3">
                    <div class="col-sm-6"><label for="closure-start" class="form-label">From date</label><input id="closure-start" name="start_date" type="date" min="{{ $today }}" value="{{ $old('closure', 'start_date') }}" @class(['form-control', 'is-invalid' => $errors->closure->has('start_date')]) required></div>
                    <div class="col-sm-6"><label for="closure-end" class="form-label">Through date <span class="app-note">(optional)</span></label><input id="closure-end" name="end_date" type="date" min="{{ $today }}" value="{{ $old('closure', 'end_date') }}" @class(['form-control', 'is-invalid' => $errors->closure->has('end_date')])></div>
                    <div class="col-12"><label for="closure-reason" class="form-label">Reason residents will see</label><input id="closure-reason" name="reason" type="text" maxlength="255" value="{{ $old('closure', 'reason') }}" @class(['form-control', 'is-invalid' => $errors->closure->has('reason')]) required></div>
                </div>
                <div class="service-form-actions mt-3"><button type="submit" class="btn btn-primary" data-saving-label="Saving…">Close dates</button></div>
            </form>
        </section></div>

        <div class="col-xl-6"><section class="dashboard-panel service-form-panel h-100" aria-labelledby="weekly-heading" data-weekly-form>
            <div class="dashboard-panel-heading"><div><h3 id="weekly-heading" class="h5 mb-0">Close weekly</h3><p class="panel-description">The office is closed on these weekdays. Leave the end date empty for no end.</p></div></div>
            <form method="POST" action="{{ route('admin.schedules.closures.store') }}" class="service-form" data-service-submit>
                @csrf
                @include('admin.schedules.partials.calendar-return')
                <input type="hidden" name="type" value="weekly">
                @if($errors->weekly->any())<div class="alert alert-danger" role="alert">{{ $errors->weekly->first() }}</div>@endif
                <div class="row g-3">
                    <div class="col-12"><fieldset><legend class="form-label fs-6">Closed every</legend>
                        @foreach($weekdays as $number => $name)
                            <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="weekly-day-{{ $number }}" name="weekdays[]" value="{{ $number }}" @checked(in_array($number, $oldDays('weekly'), true))><label class="form-check-label" for="weekly-day-{{ $number }}">{{ substr($name, 0, 3) }}</label></div>
                        @endforeach
                    </fieldset></div>
                    <div class="col-sm-6"><label for="weekly-start" class="form-label">Starting</label><input id="weekly-start" name="start_date" type="date" min="{{ $today }}" value="{{ $old('weekly', 'start_date', $today) }}" @class(['form-control', 'is-invalid' => $errors->weekly->has('start_date')]) required></div>
                    <div class="col-sm-6"><label for="weekly-end" class="form-label">Until <span class="app-note">(optional)</span></label><input id="weekly-end" name="end_date" type="date" min="{{ $today }}" value="{{ $old('weekly', 'end_date') }}" @class(['form-control', 'is-invalid' => $errors->weekly->has('end_date')])></div>
                    <div class="col-12"><label for="weekly-reason" class="form-label">Reason residents will see</label><input id="weekly-reason" name="reason" type="text" maxlength="255" value="{{ $old('weekly', 'reason') }}" @class(['form-control', 'is-invalid' => $errors->weekly->has('reason')]) required></div>
                </div>
                <div class="service-form-actions mt-3"><button type="submit" class="btn btn-primary" data-saving-label="Saving…">Close weekly</button></div>
            </form>
        </section></div>

        <div class="col-xl-6"><section class="dashboard-panel service-form-panel h-100" aria-labelledby="open-day-heading" data-open-day-form>
            <div class="dashboard-panel-heading"><div><h3 id="open-day-heading" class="h5 mb-0">Open day</h3><p class="panel-description">Open one date that a weekly closure would close, for example a Saturday service day. It does not reopen closed date ranges.</p></div></div>
            <form method="POST" action="{{ route('admin.schedules.open-days.store') }}" class="service-form" data-service-submit>
                @csrf
                @include('admin.schedules.partials.calendar-return')
                @if($errors->openDay->any())<div class="alert alert-danger" role="alert">{{ $errors->openDay->first() }}</div>@endif
                <div class="row g-3">
                    <div class="col-sm-6"><label for="open-day-date" class="form-label">Date</label><input id="open-day-date" name="date" type="date" min="{{ $today }}" value="{{ $old('openDay', 'date') }}" @class(['form-control', 'is-invalid' => $errors->openDay->has('date')]) required></div>
                    <div class="col-sm-6"><label for="open-day-reason" class="form-label">Note <span class="app-note">(optional)</span></label><input id="open-day-reason" name="reason" type="text" maxlength="255" value="{{ $old('openDay', 'reason') }}" @class(['form-control', 'is-invalid' => $errors->openDay->has('reason')])></div>
                </div>
                <div class="service-form-actions mt-3"><button type="submit" class="btn btn-primary" data-saving-label="Saving…">Add open day</button></div>
            </form>
        </section></div>

        <div class="col-12"><section class="dashboard-panel" aria-labelledby="closure-list-heading" data-closure-list>
            <div class="dashboard-panel-heading"><div><h3 id="closure-list-heading" class="h5 mb-0">Current and upcoming closures</h3><p class="panel-description">Removing a closure opens its dates again unless another closure covers them.</p></div></div>
            @if($closures->isEmpty() && $openDays->isEmpty())
                <p class="px-3 pb-3 mb-0 text-secondary">No closures or open days are set.</p>
            @else
                <ul class="list-unstyled mb-0 px-3 pb-3">
                    @foreach($closures as $closure)
                        <li class="d-flex flex-wrap align-items-center gap-2 border-top py-2" data-closure-item="{{ $closure->id }}">
                            <div class="flex-grow-1 min-w-0"><strong>Closed: {{ $closure->label() }}</strong><span class="d-block text-secondary small text-break">{{ $closure->reason }}</span></div>
                            <form method="POST" action="{{ route('admin.schedules.closures.destroy', $closure) }}" data-service-submit>@csrf @method('DELETE')@include('admin.schedules.partials.calendar-return')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove closure: {{ $closure->label() }}" data-saving-label="Removing…">Remove</button></form>
                        </li>
                    @endforeach
                    @foreach($openDays as $openDay)
                        <li class="d-flex flex-wrap align-items-center gap-2 border-top py-2" data-open-day-item="{{ $openDay->id }}">
                            <div class="flex-grow-1 min-w-0"><strong>Open day: {{ $openDay->date->format('M j, Y') }}</strong>@if($openDay->reason)<span class="d-block text-secondary small text-break">{{ $openDay->reason }}</span>@endif</div>
                            <form method="POST" action="{{ route('admin.schedules.open-days.destroy', $openDay) }}" data-service-submit>@csrf @method('DELETE')@include('admin.schedules.partials.calendar-return')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove open day {{ $openDay->date->format('M j, Y') }}" data-saving-label="Removing…">Remove</button></form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section></div>
    </div>
</section>
