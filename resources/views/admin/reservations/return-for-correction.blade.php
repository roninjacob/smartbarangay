{{--
    "Return for correction" (ResidentCorrections): babalik sa Pending na may message; hawak pa rin ang slot.
--}}
<details class="rq-fold" @if($errors->has('correction_message')) open @endif data-return-for-correction>
    <summary><x-app-icon name="edit"/><span>Something is wrong? Return it to the resident</span></summary>
    <form method="POST" action="{{ route('admin.reservations.return.store', $reservation) }}">
        @csrf
        <input type="hidden" name="expected_status" value="{{ $reservation->status->value }}">
        <label class="form-label" for="correction-message">What should the resident correct?</label>
        <textarea class="form-control" id="correction-message" name="correction_message" rows="3" minlength="10" maxlength="1000" required aria-describedby="correction-message-help" placeholder="For example: Your ID photo is blurry. Please upload a clearer one.">{{ is_string(old('correction_message')) ? old('correction_message') : '' }}</textarea>
        @error('correction_message')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
        <p class="form-text" id="correction-message-help">The resident gets this by pop-up and email. The request becomes Pending and keeps its schedule.</p>
        <button class="btn btn-secondary" type="submit" data-saving-label="Returning…">Return for correction</button>
    </form>
</details>
