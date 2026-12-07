{{-- Admin "Mark as missed": records the missed visit and cancels the request. The shared confirm dialog gives the
     required confirm_mark_missed; without JavaScript the checkbox below asks for it instead. --}}
<form method="POST" action="{{ route('admin.reservations.mark-missed.store', $reservation) }}" class="{{ $compact ?? false ? 'text-start' : 'mt-3' }}" data-service-submit
      data-confirm="Mark request #{{ $reservation->id }} as missed?" data-confirm-detail="I confirmed the resident missed the appointment. This cancels the request and frees the slot." data-confirm-action="Mark as missed">
    @csrf
    <input type="hidden" name="expected_status" value="{{ $reservation->status->value }}">
    <input type="hidden" name="confirm_mark_missed" value="" data-confirm-value="1">
    <noscript><div class="form-check my-2"><input id="confirm-mark-missed-{{ $reservation->id }}" class="form-check-input" type="checkbox" name="confirm_mark_missed" value="1" required><label class="form-check-label" for="confirm-mark-missed-{{ $reservation->id }}">I confirmed the resident missed the appointment.</label></div></noscript>
    <button class="btn btn-sm btn-outline-danger" type="submit">Mark as missed</button>
    <p class="app-note mt-2 mb-0">Cancels this request and frees the slot.</p>
</form>
