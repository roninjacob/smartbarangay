{{--
    "Close without release" ni admin: tinatapos ang iniwang Ready for Pickup request na bayad o naka-check in
    na. Ang shared confirm dialog ang nagbibigay ng kailangang confirmation; kapag walang JavaScript, ang
    checkbox sa ibaba ang nagtatanong.
--}}
<form method="POST" action="{{ route('admin.reservations.close-without-release.store', $reservation) }}"
      data-confirm="Close request #{{ $reservation->id }} without release?" data-confirm-detail="The document will not be released and the QR ticket stops working. The resident receives your reason. You can reopen it within 30 days." data-confirm-action="Close without release">
    @csrf
    <input type="hidden" name="expected_status" value="{{ $reservation->status->value }}">
    <input type="hidden" name="confirm_close_without_release" value="" data-confirm-value="1">
    <label class="form-label" for="close-reason">Reason for the resident</label>
    <textarea id="close-reason" class="form-control" name="close_reason" rows="2" minlength="10" maxlength="500" required aria-describedby="close-reason-help">{{ is_string(old('close_reason')) ? old('close_reason') : '' }}</textarea>
    @error('close_reason')<p class="text-danger mb-0">{{ $message }}</p>@enderror
    <noscript><div class="form-check my-2"><input id="confirm-close-without-release" class="form-check-input" type="checkbox" name="confirm_close_without_release" value="1" required><label class="form-check-label" for="confirm-close-without-release">I confirmed the document will not be released.</label></div></noscript>
    <button class="btn btn-sm btn-outline-danger mt-3" type="submit">Close without release</button>
    <p id="close-reason-help" class="app-note mt-2 mb-0">For a resident who paid or checked in but never collected the document. Frees the slot and blocks the QR ticket and the certificate.@if($reservation->payment) The payment record is kept as it is. This system has no refunds: the barangay office handles any refund manually.@endif</p>
</form>
