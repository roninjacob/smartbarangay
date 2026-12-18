{{--
    "Reopen request": binubuksan ulit ang request na tinapos ng office ($reopen: target, block, other, days;
    ReopenRequests).
--}}
<x-ui.card icon="refresh" :title="$detail->reopenTitle()" heading-id="reopen-heading" class="rq-card" data-reveal data-reopen-request>
    @error('followup')<p class="alert alert-danger" role="alert">{{ $message }}</p>@enderror
    @error('pickup')<p class="alert alert-danger" role="alert">{{ $message }}</p>@enderror
    @if($reopen['block'])
        <p class="rq-lock" data-reopen-block><x-app-icon name="lock"/><span>It cannot be reopened. {{ $reopen['block'] }}@if($reopen['other']) <a href="{{ route('admin.reservations.show', $reopen['other']) }}">Open request #{{ $reopen['other']->id }}</a>@endif</span></p>
    @else
        <p>It becomes <b>{{ $reopen['target']->label() }}</b> again and the resident is told.{{ $reopen['target'] === \App\Enums\ReservationStatus::ReadyForPickup ? '' : ' The appointment stays the same.' }}</p>
        <form method="POST" action="{{ route('admin.reservations.reopen.store', $reservation) }}" data-confirm="Reopen request #{{ $reservation->id }}?"
            data-confirm-detail="It becomes {{ $reopen['target']->label() }} again and the resident is notified." data-confirm-action="Reopen request" data-confirm-tone="primary">
            @csrf
            @if($reopen['days'] !== [])
                <label class="form-label" for="reopen-day">Pickup day <span class="rv-tag">Optional</span></label>
                <select class="form-select mb-3" id="reopen-day" name="pickup_date"><option value="">Any office day</option>@foreach($reopen['days'] as $day)<option value="{{ $day->toDateString() }}" @selected(old('pickup_date') === $day->toDateString())>{{ $day->format('l, F j') }}</option>@endforeach</select>
            @endif
            <label class="form-label" for="reopen-reason">Reason (Admin only)</label>
            <textarea id="reopen-reason" class="form-control" name="reopen_reason" rows="2" minlength="5" maxlength="500" required>{{ is_string(old('reopen_reason')) ? old('reopen_reason') : '' }}</textarea>
            @error('reopen_reason')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
            <button class="btn btn-primary mt-3" type="submit"><x-app-icon name="refresh"/>Reopen request</button>
        </form>
    @endif
</x-ui.card>
