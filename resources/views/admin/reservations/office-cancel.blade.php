{{-- Admin "Cancel by office": cancels an Approved or Ready for Pickup request with a reason the resident sees. Uses the page's required-confirmation pattern. --}}
@php $officeCancelBlock = app(\App\Services\ReservationFollowups::class)->officeCancelBlock($reservation); @endphp
@if($officeCancelBlock === null)
    <form method="POST" action="{{ route('admin.reservations.office-cancel.store', $reservation) }}" class="mt-3" data-service-submit>
        @csrf
        <input type="hidden" name="expected_status" value="{{ $reservation->status->value }}">
        <label class="form-label" for="office-cancel-reason">Reason for the resident</label>
        <textarea id="office-cancel-reason" class="form-control" name="reason" rows="2" minlength="10" maxlength="500" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
        @error('reason')<p class="text-danger mb-0">{{ $message }}</p>@enderror
        <div class="form-check my-3">
            <input id="confirm-office-cancel" class="form-check-input" type="checkbox" name="confirm_office_cancel" value="1" required>
            <label class="form-check-label" for="confirm-office-cancel">I confirmed this request should be cancelled.</label>
        </div>
        <button class="btn btn-outline-danger w-100" type="submit">Cancel by office</button>
        <p class="app-note mt-2 mb-0">Cancels this request, frees the slot and sends the reason to the resident.</p>
    </form>
@elseif(in_array($reservation->status, [\App\Enums\ReservationStatus::Approved, \App\Enums\ReservationStatus::ReadyForPickup], true))
    <p class="app-note mt-3">Cancel by office: {{ $officeCancelBlock }}</p>
@endif
