{{--
    Fields ng requirement, shared ng quick add form (step 2) at edit page. Ang $prefix ay para unique ang ids.
--}}
<div class="sv-fields">
    <div class="ui-field">
        <label for="{{ $prefix }}-name" class="form-label">Requirement Name <span class="sv-optional">(required)</span></label>
        <input id="{{ $prefix }}-name" name="name" type="text" @class(['form-control', 'is-invalid' => $errors->has('name')]) value="{{ is_string(old('name', $requirement->name)) ? old('name', $requirement->name) : '' }}" required maxlength="255" placeholder="For example: Valid ID" aria-describedby="{{ $prefix }}-name-help{{ $errors->has('name') ? ' '.$prefix.'-name-error' : '' }}" @if($errors->has('name')) aria-invalid="true" @endif>
        <p id="{{ $prefix }}-name-help" class="form-text">The file residents upload. Each name is used once per service.</p>
        @error('name')<p id="{{ $prefix }}-name-error" class="invalid-feedback d-block">{{ $message }}</p>@enderror
    </div>
    <div class="ui-field">
        <label for="{{ $prefix }}-description" class="form-label">Note for residents <span class="sv-optional">(optional)</span></label>
        <textarea id="{{ $prefix }}-description" name="description" rows="2" maxlength="5000" @class(['form-control', 'is-invalid' => $errors->has('description')]) placeholder="For example: front and back, clear photo" aria-describedby="{{ $prefix }}-description-help{{ $errors->has('description') ? ' '.$prefix.'-description-error' : '' }}" @if($errors->has('description')) aria-invalid="true" @endif>{{ is_string(old('description', $requirement->description)) ? old('description', $requirement->description) : '' }}</textarea>
        <p id="{{ $prefix }}-description-help" class="form-text">Up to 5,000 characters.</p>
        @error('description')<p id="{{ $prefix }}-description-error" class="invalid-feedback d-block">{{ $message }}</p>@enderror
    </div>
    <fieldset class="ui-field sv-choice">
        <legend class="form-label">Must residents upload it?</legend>
        <div class="sv-segmented">
            <input class="btn-check" type="radio" name="is_required" id="{{ $prefix }}-required" value="1" @checked(in_array(old('is_required', $requirement->is_required), [true, 1, '1'], true)) required>
            <label class="btn" for="{{ $prefix }}-required"><x-app-icon name="check"/>Required</label>
            <input class="btn-check" type="radio" name="is_required" id="{{ $prefix }}-optional" value="0" @checked(in_array(old('is_required', $requirement->is_required), [false, 0, '0'], true))>
            <label class="btn" for="{{ $prefix }}-optional">Optional</label>
        </div>
        <p class="form-text">Residents must upload required files before they can submit a request.</p>
        @error('is_required')<p class="invalid-feedback d-block">{{ $message }}</p>@enderror
    </fieldset>
</div>
