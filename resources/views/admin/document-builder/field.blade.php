{{-- Service setup step 3: form para magdagdag o mag-edit ng field ng certificate. --}}
@extends('admin.services.setup')
@section('setup')
<form method="POST" action="{{ $field->exists ? route('admin.services.document-fields.update', [$service, $field]) : route('admin.services.document-fields.store', $service) }}" class="sv-field-form" data-builder-field autocomplete="off" data-unsaved="Certificate detail" data-draft="detail">
    @csrf @if($field->exists) @method('PUT') @endif
    <input type="hidden" name="version" value="{{ $template->version }}">
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please correct these settings.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <x-ui.card icon="edit" :title="$field->exists ? 'Edit a detail' : 'Add a detail'" subtitle="A detail is one piece of information printed on the certificate." heading-id="field-heading">
        <fieldset class="ui-field">
            <legend class="form-label">Who provides it?</legend>
            <div class="sv-seg-cards">
                <x-ui.option-card name="source" value="custom" id="field-source-custom" :checked="old('source', $field->source) === 'custom'" data-builder-source>
                    <span class="rv-option-title">The resident answers it</span><span class="rv-option-text">Asked on the request form, like a purpose.</span>
                </x-ui.option-card>
                <x-ui.option-card name="source" value="system" id="field-source-system" :checked="old('source', $field->source) === 'system'" data-builder-source>
                    <span class="rv-option-title">From the resident’s account</span><span class="rv-option-text">Filled in automatically, like the full name.</span>
                </x-ui.option-card>
            </div>
        </fieldset>

        <div class="ui-field sv-when" data-builder-when="system">
            <label class="form-label" for="field-system">Which detail?</label>
            <select id="field-system" class="form-select" data-builder-system>
                <option value="">Choose a detail…</option>
                @foreach($systemFields as $system)<option value="{{ $system['name'] }}" data-type="{{ $system['type'] }}" data-label="{{ $system['label'] }}" @selected(old('field_name', $field->field_name) === $system['name'])>{{ $system['label'] }}</option>@endforeach
            </select>
            <p class="form-text">Choosing one fills in the short name and type for you. Age uses the request date; document dates use the issue date.</p>
        </div>

        <div class="sv-pair">
            <div class="ui-field">
                <label for="field-label" class="form-label">What the resident fills in</label>
                <input id="field-label" class="form-control" name="label" value="{{ is_string(old('label', $field->label)) ? old('label', $field->label) : '' }}" maxlength="150" required placeholder="For example: Purpose" aria-describedby="field-label-help" data-builder-label>
                <p class="form-text" id="field-label-help">The question on the request form, and the name in the designer.</p>
            </div>
            <div class="ui-field">
                <label for="field-name" class="form-label">Shown on the certificate as</label>
                <input id="field-name" class="form-control" name="field_name" value="{{ is_string(old('field_name', $field->field_name)) ? old('field_name', $field->field_name) : '' }}" maxlength="64" pattern="[a-z][a-z0-9_]*" required placeholder="purpose" aria-describedby="field-name-help" data-builder-name>
                <p class="form-text" id="field-name-help">A short code: lowercase letters, numbers and _ only.</p>
            </div>
        </div>

        <fieldset class="ui-field">
            <legend class="form-label">Must the resident answer?</legend>
            <div class="sv-segmented">
                <input class="btn-check" type="radio" name="is_required" id="field-required-yes" value="1" @checked((bool) old('is_required', $field->is_required)) data-builder-required>
                <label class="btn" for="field-required-yes"><x-app-icon name="check"/>Yes, required</label>
                <input class="btn-check" type="radio" name="is_required" id="field-required-no" value="0" @checked(! old('is_required', $field->is_required)) data-builder-required>
                <label class="btn" for="field-required-no">No, optional</label>
            </div>
        </fieldset>
    </x-ui.card>

    <x-ui.card icon="text" title="Kind of answer" subtitle="This sets the input residents see." heading-id="field-type-heading">
        <fieldset class="rv-options sv-type-grid" aria-labelledby="field-type-heading">
            @foreach($types as $value => $type)
                <x-ui.option-card name="field_type" :value="$value" :id="'field-type-'.$value" :checked="old('field_type', $field->field_type->value) === $value" data-builder-type>
                    <span class="sv-type-icon" aria-hidden="true"><x-app-icon :name="$type['icon']"/></span>
                    <span class="rv-option-title">{{ $type['label'] }}</span>
                    <span class="rv-option-text">{{ $type['example'] }}</span>
                    <span class="sv-type-sample">{{ $type['sample'] }}</span>
                </x-ui.option-card>
            @endforeach
        </fieldset>
        <div class="sv-pair">
            <div class="ui-field sv-when" data-builder-for="text"><label for="field-max-length" class="form-label">Longest answer, in letters <span class="sv-optional">(optional)</span></label><input id="field-max-length" type="number" class="form-control" name="max_length" min="1" max="1000" value="{{ is_scalar(old('max_length', $field->validation_rules['max_length'] ?? '')) ? old('max_length', $field->validation_rules['max_length'] ?? '') : '' }}"></div>
            <div class="ui-field sv-when" data-builder-for="number"><label for="field-min" class="form-label">Smallest number <span class="sv-optional">(optional)</span></label><input id="field-min" type="number" step="any" class="form-control" name="min_value" min="-1000000000" max="1000000000" value="{{ is_scalar(old('min_value', $field->validation_rules['min'] ?? '')) ? old('min_value', $field->validation_rules['min'] ?? '') : '' }}"></div>
            <div class="ui-field sv-when" data-builder-for="number"><label for="field-max" class="form-label">Largest number <span class="sv-optional">(optional)</span></label><input id="field-max" type="number" step="any" class="form-control" name="max_value" min="-1000000000" max="1000000000" value="{{ is_scalar(old('max_value', $field->validation_rules['max'] ?? '')) ? old('max_value', $field->validation_rules['max'] ?? '') : '' }}"></div>
        </div>
        <div class="ui-field sv-when" data-builder-for="dropdown"><label for="field-options" class="form-label">Choices</label><textarea id="field-options" name="options_text" class="form-control" rows="4" maxlength="6000" placeholder="One choice per line" data-builder-options>{{ is_string(old('options_text', implode("\n", $field->options ?? []))) ? old('options_text', implode("\n", $field->options ?? [])) : '' }}</textarea><p class="form-text">One choice per line. Up to 50 different choices, 100 letters each.</p></div>
        <div class="ui-field mb-0"><label for="field-order" class="form-label">Order on the request form</label><input id="field-order" type="number" name="sort_order" class="form-control sv-short" value="{{ is_scalar(old('sort_order', $field->sort_order)) ? old('sort_order', $field->sort_order) : 0 }}" min="0" max="10000" required><p class="form-text">Smaller numbers come first.</p></div>
    </x-ui.card>

    <input type="hidden" name="has_position" value="{{ $position ? 1 : 0 }}">
    @if($position)
        @foreach(['page_number','x_position','y_position','width','height','font_size','alignment','text_behavior'] as $attribute)
            <input type="hidden" name="position[{{ $attribute }}]" value="{{ $position->$attribute }}">
        @endforeach
    @endif

    <x-ui.action-bar class="sv-actions">
        <a class="btn btn-secondary" href="{{ route('admin.services.document-configuration.index', $service) }}">Cancel</a>
        <button class="btn btn-primary" type="submit" data-saving-label="Saving…"><x-app-icon name="check"/>Save field</button>
    </x-ui.action-bar>
</form>
@endsection

@section('setup-aside')
<div class="sv-preview" data-builder-preview aria-labelledby="field-preview-heading">
    <h3 class="sv-preview-title" id="field-preview-heading"><x-app-icon name="eye"/>What the resident sees</h3>
    <div class="sv-preview-box" aria-hidden="true">
        <span class="sv-preview-label"><span data-preview-label>{{ $field->label ?: 'Your question' }}</span> <small data-preview-optional>{{ $field->is_required ? '' : '(optional)' }}</small></span>
        <span class="sv-preview-input" data-preview-input>Employment</span>
    </div>
    <p class="sv-preview-note" data-preview-system hidden>Residents do not see this one. It comes from their account.</p>
    <p class="sv-preview-note">Then place it on the page with <a href="{{ route('admin.services.document-layout.edit', $service) }}">Design Document Layout</a>.</p>
</div>
@endsection
