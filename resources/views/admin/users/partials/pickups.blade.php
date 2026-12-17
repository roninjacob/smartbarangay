{{-- How often this resident missed a pickup (information only) and the "Pay first before printing" switch. --}}
<x-ui.card id="pay-first" icon="bag" title="Pickups and printing" heading-id="pickups-heading" class="rq-card" data-reveal>
    <p class="ra-missed"><span @class(['ra-missed-count', 'is-some' => $missedPickups > 0])>{{ $missedPickups }}</span><span><b>Missed pickups: {{ $missedPickups }}</b><small>For your information only.</small></span></p>
    <form method="POST" action="{{ route('admin.users.pay-first', $resident) }}">
        @csrf @method('PATCH')
        <input type="hidden" name="pay_first" value="0">
        <div class="form-check form-switch"><input class="form-check-input" id="pay-first-switch" type="checkbox" role="switch" name="pay_first" value="1" @checked($resident->pay_first_before_printing) aria-describedby="pay-first-help"><label class="form-check-label" for="pay-first-switch"><b>Pay first before printing</b></label></div>
        <p class="form-text" id="pay-first-help">The resident is asked to pay at the barangay hall before the office prints.</p>
        <label class="form-label" for="pay-first-note">Note <span class="app-note">(optional, Admin only)</span></label>
        <input class="form-control" id="pay-first-note" name="pay_first_note" type="text" maxlength="500" value="{{ old('pay_first_note', $resident->pay_first_note) }}">
        @if($errors->payFirst->any())<p class="text-danger mb-0" role="alert">{{ $errors->payFirst->first() }}</p>@endif
        <button class="btn btn-sm btn-primary mt-3" type="submit" data-saving-label="Saving…">Save</button>
    </form>
</x-ui.card>
