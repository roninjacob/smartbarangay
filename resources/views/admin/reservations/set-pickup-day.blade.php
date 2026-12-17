{{-- The office writes down another pickup day, for example after a phone call (PickupPlans::setDay). --}}
<details class="rq-fold" @if($errors->has('office_pickup_date') || $errors->has('pickup')) open @endif data-set-pickup-day>
    <summary><x-app-icon name="calendar"/><span>Set another pickup day</span></summary>
    <form method="POST" action="{{ route('admin.reservations.pickup-day.store', $reservation) }}">
        @csrf
        <label class="form-label" for="office-pickup-date">Day the resident will come</label>
        <select class="form-select" id="office-pickup-date" name="office_pickup_date" required><option value="">Choose an open day</option>@foreach($pickupDays as $day)<option value="{{ $day->toDateString() }}" @selected(old('office_pickup_date') === $day->toDateString())>{{ $day->format('l, F j') }}</option>@endforeach</select>
        @error('office_pickup_date')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
        @error('pickup')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
        <p class="form-text">The resident is told, and the request moves to Print today of that day.</p>
        <button class="btn btn-secondary" type="submit" data-saving-label="Saving…">Save pickup day</button>
    </form>
</details>
