{{--
    Vino-void ang bayad na mali ang pagka-record, hindi binubura (ReservationPayments::void). Hindi ito
    refund.
--}}
<details class="rq-fold" @if($errors->hasAny(['void_reason', 'current_password', 'void_payment', 'payment_id'])) open @endif data-void-payment>
    <summary><x-app-icon name="alert"/><span>Recorded by mistake?</span></summary>
    <form method="POST" action="{{ route('admin.reservations.payment.void', $reservation) }}">
        @csrf
        <input type="hidden" name="payment_id" value="{{ $reservation->payment->id }}">
        @error('void_payment')<p class="alert alert-danger" role="alert">{{ $message }}</p>@enderror
        <label class="form-label" for="void-reason">What went wrong?</label>
        <input class="form-control @error('void_reason') is-invalid @enderror" id="void-reason" name="void_reason" value="{{ is_string(old('void_reason')) ? old('void_reason') : '' }}" minlength="5" maxlength="500" required>
        @error('void_reason')<p class="invalid-feedback d-block" role="alert">{{ $message }}</p>@enderror
        <label class="form-label mt-3" for="void-password">Your password</label>
        <input class="form-control @error('current_password') is-invalid @enderror" id="void-password" name="current_password" type="password" autocomplete="current-password" maxlength="72" required>
        @error('current_password')<p class="invalid-feedback d-block" role="alert">{{ $message }}</p>@enderror
        <p class="form-text">The record is kept and marked void, so you can record the correct payment. This is not a refund.</p>
        <button class="btn btn-outline-danger" type="submit" data-saving-label="Saving…">Void this payment</button>
    </form>
</details>
