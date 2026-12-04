<form method="POST" action="{{ route('admin.users.residency', $resident) }}" data-residency-form>
    @csrf @method('PATCH')
    <input type="hidden" name="expected_residency_revision" value="{{ $resident->residency_revision }}">
    <div class="mb-3"><label for="residency_status" class="form-label">Residency decision</label><select id="residency_status" name="residency_status" class="form-select" required>
        <option value="">Choose a decision</option>
        @foreach([\App\Enums\ResidencyStatus::Approved, \App\Enums\ResidencyStatus::NeedsCorrection, \App\Enums\ResidencyStatus::Rejected] as $state)<option value="{{ $state->value }}" @selected(old('residency_status') === $state->value)>{{ $state->label() }}</option>@endforeach
    </select></div>
    <div class="mb-3"><label for="resident_message" class="form-label">Message to resident</label><textarea id="resident_message" name="resident_message" class="form-control" rows="3" maxlength="1000">{{ old('resident_message') }}</textarea><p class="form-text">Explain requested corrections or rejection. This message is visible to the resident.</p></div>
    <button class="btn btn-primary" type="submit">Save residency decision</button>
</form>
