@php
    $identityUser = $identityUser ?? null;
    $identityProfile = $identityProfile ?? null;
    // Registration groups the same fields into two fieldsets; Profile keeps the single original fieldset.
    $identityGrouped = $identityGrouped ?? false;
    $flaggedFields = $flaggedFields ?? [];
    $identityFields = [
        'first_name' => ['First name', true, 80, 'given-name'],
        'middle_name' => ['Middle name', false, 80, 'additional-name'],
        'last_name' => ['Last name', true, 80, 'family-name'],
        'suffix' => ['Suffix', false, 20, 'honorific-suffix'],
        'birthdate' => ['Date of birth', true, null, 'bday'],
        'contact_number' => ['Contact number', true, 30, 'tel'],
        'house_unit_number' => ['House / Unit number', false, 80, 'address-line1'],
        'address_street' => ['Street / Sitio / Purok', true, 255, 'address-line2'],
        'address_zone_purok' => ['Additional zone / purok', false, 120, null],
    ];
    // $sitioMode, $sitioOptions and $currentSitioId come from ResidentAccountComposer.
    if ($sitioMode) {
        unset($identityFields['address_zone_purok']);
        $identityFields['address_street'] = ['Street / landmark', false, 255, 'address-line2'];
        $identityFields['sitio_id'] = ['Sitio', true, null, null];
    }
    $identityGroups = $identityGrouped
        ? ['Personal information' => array_slice($identityFields, 0, 6, true), 'Address' => array_slice($identityFields, 6, null, true)]
        : ['Resident information' => $identityFields];
@endphp
@foreach($identityGroups as $groupLegend => $groupFields)
<fieldset @class(['mb-4' => ! $identityGrouped, 'au-fieldset' => $identityGrouped])>
    <legend @class(['h5 mb-3' => ! $identityGrouped])>{{ $groupLegend }}</legend>
    @if(! $identityGrouped || $loop->first)
    <p class="form-text mb-3">Use your name and residential address as recorded on your supporting documents. Optional fields may be left blank.</p>
    @endif
    <div class="row g-3">
        @foreach($groupFields as $field => [$label, $required, $length, $autocomplete])
            @php
                $stored = in_array($field, [...\App\Services\ResidentIdentity::NAME_FIELDS, 'contact_number']) ? $identityUser?->$field : $identityProfile?->$field;
                $stored = $stored instanceof \Carbon\CarbonInterface ? $stored->toDateString() : $stored;
                $inputValue = old($field, $stored);
            @endphp
            <div data-identity-field @class(['col-md-6', 'pf-field is-flagged' => in_array($field, $flaggedFields, true)])>
                <label for="{{ $field }}" class="form-label">{{ $label }}@unless($required)<span class="text-secondary fw-normal"> (optional)</span>@endunless</label>
                @if($field === 'sitio_id')
                    @php($selectedSitio = (string) old('sitio_id', $currentSitioId))
                    <select id="sitio_id" name="sitio_id" @class(['form-select', 'is-invalid' => $errors->has('sitio_id')]) required data-sitio-select
                        @error('sitio_id') aria-invalid="true" aria-describedby="sitio_id-error" @enderror>
                        <option value="">Choose your sitio</option>
                        @foreach($sitioOptions as $option)
                            <option value="{{ $option->id }}" @selected($selectedSitio === (string) $option->id)>{{ $option->name }}@unless($option->is_active) (no longer offered)@endunless</option>
                        @endforeach
                    </select>
                    @error('sitio_id')<div class="invalid-feedback" id="sitio_id-error">{{ $message }}</div>@enderror
                @else
                <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'birthdate' ? 'date' : ($field === 'contact_number' ? 'tel' : 'text') }}"
                    value="{{ is_string($inputValue) ? $inputValue : '' }}" @class(['form-control', 'is-invalid' => $errors->has($field)])
                    @required($required) @if($length) maxlength="{{ $length }}" @endif
                    @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
                    @if($field === 'birthdate') max="{{ now('Asia/Manila')->toDateString() }}" @endif
                    @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
                @if($field === 'contact_number')<p class="form-text mb-0">Use 0917 123 4567, +63 917 123 4567 or a landline with area code.</p>@endif
                @if($field === 'address_street' && ($streetDuplicatesSitio ?? false))<p class="form-text mb-0" data-street-duplicates-sitio>Your sitio is already part of your address. You can leave Street / landmark blank.</p>@endif
                @endif
                @if(in_array($field, $flaggedFields, true))<p class="pf-flag" data-correction-field="{{ $field }}"><x-app-icon name="alert"/>The office asked you to correct this.</p>@endif
            </div>
        @endforeach
        @if(! $identityGrouped || $loop->last)
        <div class="col-12"><p class="form-text mb-0"><strong>Barangay Calayo, Nasugbu, Batangas</strong><br>Your barangay, municipality and province are fixed for SmartBarangay.</p></div>
        @endif
    </div>
</fieldset>
@endforeach
