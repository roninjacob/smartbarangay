{{-- Resident demographics: its own form and route; the page-level error summary in profile/edit covers its errors. --}}
<x-ui.card class="pf-section is-demographics" id="resident-demographics" title="Demographic information" heading-id="demographic-heading" subtitle="Optional here; a document may require specific information.">
    <x-slot:actions><span class="pf-section-icon" aria-hidden="true"><x-app-icon name="document"/></span></x-slot:actions>
        <p class="pf-hint">Updates apply to new requests and do not rewrite existing requests. Emergency contacts stay private and are not mapped to certificates.</p>
        <form method="POST" action="{{ route('resident.profile.demographics.update') }}" data-service-submit>
            @csrf @method('PUT')
            <div class="pf-fields">
                @foreach(['civil_status' => 'Civil status', 'occupation' => 'Occupation', 'emergency_contact_name' => 'Emergency contact name', 'emergency_contact_number' => 'Emergency contact number'] as $field => $label)
                    <div class="pf-field">
                        <label class="form-label" for="{{ $field }}">{{ $label }}<span class="pf-optional"> (optional)</span></label>
                        @php($fieldValue = old($field, $residentProfile?->{$field}))
                        <input id="{{ $field }}" type="{{ $field === 'emergency_contact_number' ? 'tel' : 'text' }}" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror" value="{{ is_string($fieldValue) ? $fieldValue : '' }}" maxlength="{{ \App\Models\ResidentProfile::TEXT_LENGTHS[$field] }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                        @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
            <div class="pf-actions">
                @if($user->canSubmitReservations() && session('reservation_wizard.resident_id') === auth()->id() && session('reservation_wizard.service_id'))
                    <a class="btn btn-outline-primary" href="{{ route('resident.reservations.requirements') }}">Return to document form</a>
                @elseif($user->canSubmitReservations())
                    <a class="btn btn-outline-primary" href="{{ route('resident.reservations.create') }}">Start a document request</a>
                @endif
                <button type="submit" class="btn btn-primary" data-saving-label="Saving…"><x-app-icon name="check"/>Save resident profile</button>
            </div>
        </form>
</x-ui.card>
