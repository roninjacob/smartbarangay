{{--
    Residency decision ($residency: ResidencyReviewPresenter). May sariling confirm-dialog text ang bawat
    option; pumipili lang ng option ang quick buttons, kaya parehong form at server rules. Ipinapakita ng
    residency-review.js ang field list kapag pagpapaayos lang; kapag walang JavaScript, kita ito pero hindi
    pinapansin sa ibang decision.
--}}
<form method="POST" action="{{ route('admin.users.residency', $resident) }}" data-residency-form data-confirm="Save this residency decision?" data-confirm-action="Save decision" data-confirm-tone="primary" data-confirm-from="#residency_status">
    @csrf @method('PATCH')
    <input type="hidden" name="expected_residency_revision" value="{{ $resident->residency_revision }}">
    <div class="rd-quick" role="group" aria-label="Quick decision" data-residency-quick hidden>
        @foreach($residency->decisions() as $decision)
            <button type="button" class="rd-choice is-{{ $decision['value'] }}" data-decision="{{ $decision['value'] }}" aria-pressed="false"><x-app-icon :name="$decision['icon']"/>{{ $decision['short'] }}</button>
        @endforeach
    </div>
    <div class="mb-3"><label for="residency_status" class="form-label">Residency decision</label><select id="residency_status" name="residency_status" class="form-select" required>
        <option value="">Choose a decision</option>
        @foreach($residency->decisions() as $decision)
            <option value="{{ $decision['value'] }}" data-confirm="{{ $decision['title'] }}" data-confirm-detail="{{ $decision['detail'] }}" data-confirm-action="{{ $decision['confirm'] }}" data-confirm-tone="{{ $decision['tone'] }}" @selected(old('residency_status') === $decision['value'])>{{ $decision['label'] }}</option>
        @endforeach
    </select></div>
    <fieldset class="rd-fields mb-3" data-residency-fields>
        <legend class="form-label">What must be corrected?</legend>
        @foreach($residency->correctionFields() as $field)
            <div class="form-check"><input class="form-check-input" type="checkbox" id="fix-{{ $field->value }}" name="fields_to_fix[]" value="{{ $field->value }}" @checked(in_array($field->value, (array) old('fields_to_fix', []), true))><label class="form-check-label" for="fix-{{ $field->value }}">{{ $field->label() }}</label></div>
        @endforeach
        <p class="form-text mb-0">Used only for "Profile corrections requested". The resident sees these fields highlighted.</p>
    </fieldset>
    <div class="mb-3"><label for="resident_message" class="form-label">Message to resident</label><textarea id="resident_message" name="resident_message" class="form-control" rows="3" maxlength="1000" aria-describedby="resident-message-help">{{ is_string(old('resident_message')) ? old('resident_message') : '' }}</textarea><p class="form-text" id="resident-message-help">Required for corrections and rejection. This message is visible to the resident, so please use formal wording.</p></div>
    <button class="btn btn-primary" type="submit">Save residency decision</button>
</form>
