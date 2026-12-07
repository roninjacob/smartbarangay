{{-- Resident cancellation of a Pending request: the same route, field and rules as before; the shared confirm
     dialog asks before sending (without JavaScript the form submits directly and the server rules apply). --}}
@if($reservation->status->canBeCancelledByResident())
<x-ui.card title="Cancel this request" heading-id="cancellation-heading" id="cancel-request" class="rr-cancel-card">
    <p class="app-note">You can cancel while your request is Pending. Cancellation stops processing and keeps your request history.</p>
    <form method="POST" action="{{ route('resident.reservations.cancel', $reservation) }}" data-service-submit
        data-confirm="Cancel this request?" data-confirm-detail="This Pending request will stop processing. Your request and cancellation reason will remain in its history."
        data-confirm-action="Cancel request">
        @csrf
        <label for="cancellation-reason" class="form-label">Why are you cancelling? <span class="rv-tag is-required">Required</span></label>
        <textarea id="cancellation-reason" name="reason" @class(['form-control', 'is-invalid' => $errors->has('reason')]) rows="3" maxlength="2000" required aria-describedby="cancellation-help{{ $errors->has('reason') ? ' cancellation-error' : '' }}">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
        <div id="cancellation-help" class="form-text">Explain why you no longer need this request. Maximum 2,000 characters.</div>
        @error('reason')<div class="invalid-feedback" id="cancellation-error">{{ $message }}</div>@enderror
        <button class="btn btn-outline-danger w-100 mt-3" type="submit" data-saving-label="Cancelling…"><x-app-icon name="x-circle"/>Cancel request</button>
    </form>
</x-ui.card>
@elseif($errors->has('reason'))
    <div class="alert alert-danger" role="alert">{{ $errors->first('reason') }}</div>
@endif
