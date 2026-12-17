{{-- Prompt 04b: holidays and closed days. Weekly closures and open days made before 04b still show here with Remove. --}}
<section id="closed-days" class="dashboard-panel sched-card" aria-labelledby="closed-days-heading" data-closed-days>
    <div class="sched-card-summary">
        <span class="sched-card-icon" aria-hidden="true"><x-app-icon name="calendar"/></span>
        <span class="sched-card-title"><h2 id="closed-days-heading" class="h5 mb-0">Holidays and closed days</h2>
            <span class="sched-card-line">Bookings on these days are cancelled and the residents are told why.</span></span>
    </div>
    <div class="sched-card-body">
        <form method="POST" action="{{ route('admin.schedules.closures.store') }}" class="sched-close-form" data-closure-form data-impact="{{ route('admin.schedules.closures.impact') }}">
            @csrf
            @foreach($calendarReturn as $name => $return)@if($return !== null)<input type="hidden" name="{{ $name }}" value="{{ $return }}">@endif @endforeach
            @if($errors->closure->any())<div class="alert alert-danger" role="alert">{{ $errors->closure->first() }}</div>@endif
            <div><label for="closure-start" class="form-label">From</label><input id="closure-start" name="start_date" type="date" min="{{ $today }}" required value="{{ $errors->closure->any() && is_string(old('start_date')) ? old('start_date') : '' }}" @class(['form-control', 'is-invalid' => $errors->closure->has('start_date')])></div>
            <div><label for="closure-end" class="form-label">To <span class="app-note">(optional)</span></label><input id="closure-end" name="end_date" type="date" min="{{ $today }}" value="{{ $errors->closure->any() && is_string(old('end_date')) ? old('end_date') : '' }}" @class(['form-control', 'is-invalid' => $errors->closure->has('end_date')])></div>
            <div class="sched-close-reason"><label for="closure-reason" class="form-label">Reason residents will see</label><input id="closure-reason" name="reason" type="text" maxlength="255" required aria-describedby="closure-reason-help" placeholder="For example: Barangay Day" value="{{ $errors->closure->any() && is_string(old('reason')) ? old('reason') : '' }}" @class(['form-control', 'is-invalid' => $errors->closure->has('reason')])><span class="form-text" id="closure-reason-help">At least {{ $minReason }} characters when residents are already booked.</span></div>
            <div class="sched-close-submit"><button type="submit" class="btn btn-primary" data-saving-label="Saving…"><x-app-icon name="ban"/>Close these days</button></div>
        </form>

        @if($closures->isEmpty() && $openDays->isEmpty())
            <x-ui.nothing icon="check" class="mt-3" data-closure-list>No closed days coming up.</x-ui.nothing>
        @else
            <ul class="sched-closures" data-closure-list>
                @foreach($closures as $closure)
                    <li data-closure-item="{{ $closure->id }}">
                        <div class="min-w-0"><strong>{{ $closure->label() }}</strong><span class="d-block small text-secondary text-break">{{ $closure->reason }}</span></div>
                        <form method="POST" action="{{ route('admin.schedules.closures.destroy', $closure) }}">@csrf @method('DELETE')@foreach($calendarReturn as $name => $return)@if($return !== null)<input type="hidden" name="{{ $name }}" value="{{ $return }}">@endif @endforeach<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove closure: {{ $closure->label() }}" data-saving-label="Removing…">Remove</button></form>
                    </li>
                @endforeach
                @foreach($openDays as $openDay)
                    <li data-open-day-item="{{ $openDay->id }}">
                        <div class="min-w-0"><strong>Open day: {{ $openDay->date->format('M j, Y') }}</strong>@if($openDay->reason)<span class="d-block small text-secondary text-break">{{ $openDay->reason }}</span>@endif</div>
                        <form method="POST" action="{{ route('admin.schedules.open-days.destroy', $openDay) }}" data-impact="{{ route('admin.schedules.open-days.impact', $openDay) }}">@csrf @method('DELETE')@foreach($calendarReturn as $name => $return)@if($return !== null)<input type="hidden" name="{{ $name }}" value="{{ $return }}">@endif @endforeach<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove open day {{ $openDay->date->format('M j, Y') }}" data-saving-label="Removing…">Remove</button></form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
