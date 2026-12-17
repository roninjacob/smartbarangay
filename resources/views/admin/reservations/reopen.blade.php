{{-- Admin "Reopen request": only for a missed pickup, for a limited time (ReservationFollowups::reopenBlock). --}}
<x-ui.card icon="refresh" title="Did the resident come after all?" heading-id="reopen-heading" class="rq-card" data-reveal data-reopen-request>
    <p>Reopen this missed request so the document can still be picked up. It uses no session slot.</p>
    @if($newerRequest)<p class="alert alert-warning">This resident already has a newer request for the same document: <a class="alert-link" href="{{ route('admin.reservations.show', $newerRequest) }}">Request #{{ $newerRequest->id }}</a>.</p>@endif
    @error('followup')<p class="alert alert-danger" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('admin.reservations.reopen.store', $reservation) }}" data-confirm="Reopen request #{{ $reservation->id }}?"
        data-confirm-detail="It becomes Ready for Pickup again, the QR ticket works again and the resident is notified." data-confirm-action="Reopen request" data-confirm-tone="primary">
        @csrf
        <label class="form-label" for="reopen-reason">Reason (Admin only)</label>
        <textarea id="reopen-reason" class="form-control" name="reopen_reason" rows="2" minlength="5" maxlength="500" required>{{ is_string(old('reopen_reason')) ? old('reopen_reason') : '' }}</textarea>
        @error('reopen_reason')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
        <button class="btn btn-primary mt-3" type="submit"><x-app-icon name="refresh"/>Reopen request</button>
    </form>
</x-ui.card>
