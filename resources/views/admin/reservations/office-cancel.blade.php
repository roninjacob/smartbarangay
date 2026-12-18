{{--
    "Cancel by office" ni admin: kina-cancel ang Approved o Ready for Pickup na request na may reason na
    makikita ng resident. Nasa "More actions" lang kapag available. Ang shared confirm dialog ang nagbibigay
    ng confirm_office_cancel; kapag walang JavaScript, ang checkbox sa ibaba ang nagtatanong.
--}}
<form method="POST" action="{{ route('admin.reservations.office-cancel.store', $reservation) }}"
      data-confirm="Cancel request #{{ $reservation->id }} by office?" data-confirm-detail="I confirmed this request should be cancelled. The slot is freed and the resident receives your reason." data-confirm-action="Cancel by office">
    @csrf
    <input type="hidden" name="expected_status" value="{{ $reservation->status->value }}">
    <input type="hidden" name="confirm_office_cancel" value="" data-confirm-value="1">
    <label class="form-label" for="office-cancel-reason">Reason for the resident</label>
    <textarea id="office-cancel-reason" class="form-control" name="reason" rows="2" minlength="10" maxlength="500" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
    @error('reason')<p class="text-danger mb-0">{{ $message }}</p>@enderror
    <noscript><div class="form-check my-2"><input id="confirm-office-cancel" class="form-check-input" type="checkbox" name="confirm_office_cancel" value="1" required><label class="form-check-label" for="confirm-office-cancel">I confirmed this request should be cancelled.</label></div></noscript>
    <button class="btn btn-sm btn-outline-danger mt-3" type="submit">Cancel by office</button>
    <p class="app-note mt-2 mb-0">Cancels this request, frees the slot and sends the reason to the resident.</p>
</form>
