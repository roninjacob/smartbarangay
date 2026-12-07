@if($documentTemplate)
    <dl class="rr-kv">
        <dt>Name</dt><dd>{{ $residentInformation['resident_name'] }}</dd>
        <dt>Address</dt><dd>{{ $residentInformation['resident_address'] ?? 'Not provided' }}</dd>
        <dt>Contact</dt><dd>{{ $residentInformation['resident_contact'] ?? 'Not provided' }}</dd>
        {{-- Office fields (officials, prepared by) are filled in by the office, not by the resident. --}}
        @foreach($documentTemplate->fields->whereNotIn('field_name', \App\Models\DocumentField::OFFICE_FIELDS) as $field)
            <dt>{{ $field->label }}</dt><dd>{{ ($field->source === 'system' ? ($residentInformation[$field->field_name] ?? null) : ($draft['document_answers'][$field->id] ?? null)) ?? 'Not provided' }}</dd>
        @endforeach
    </dl>
@endif
