<?php

namespace App\Services;

use App\Enums\DocumentFieldType;
use App\Models\DocumentField;
use App\Models\DocumentTemplate;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mga sagot at profile data na kailangan ng certificate ng request. */
class ReservationDocumentInformation
{
    /** Certificate setup ng service, o null kapag wala. */
    public function configuration(Service $service): ?DocumentTemplate
    {
        $template = $service->dynamicDocumentTemplate()->with(['fields' => fn ($fields) => $fields->orderBy('sort_order')->orderBy('id')->with('positions')])->first();
        if ($template && ! $template->matchesCurrentPdf()) {
            throw ValidationException::withMessages(['document' => 'This service document setup is temporarily unavailable. Please choose another service or try again after the office updates it.']);
        }
        if (! $template?->is_active) {
            return null;
        }
        if ($template->fields->isEmpty()) {
            throw ValidationException::withMessages(['document' => 'This service document setup is temporarily unavailable. Please try again after the office configures it.']);
        }
        try {
            $source = app(ReservationDocumentSource::class)->current($service);
            $positions = $template->fields->flatMap(fn ($field) => $field->positions->toArray())->all();
            app(DocumentLayout::class)->validate(Storage::disk('local')->path($source['path']), $positions);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['document' => 'This service document setup is temporarily unavailable. Please choose another service or try again after the office updates it.']);
        }

        return $template;
    }

    /** Hash ng setup para malaman kung nagbago. */
    public function signature(?DocumentTemplate $template): string
    {
        if (! $template) {
            return 'none';
        }

        return hash('sha256', json_encode([$template->id, $template->version, $template->source_revision,
            $template->fields->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values()->map(fn ($field) => [...$this->fieldSnapshot($field), 'positions' => $field->positions()->get()->map(fn ($position) => $position->only(['page_number', 'x_position', 'y_position', 'width', 'height', 'font_size', 'alignment', 'text_behavior']))->all()])->all()]));
    }

    /** Values galing sa profile ng resident. */
    public function profile(User $resident): array
    {
        // Bagong query: hawak na ng final submission ang parehong user lock ng profile writes.
        $demographics = $resident->profile()->first();
        $date = now('Asia/Manila')->toDateString();
        $birthdate = $demographics?->birthdate?->toDateString();
        $system = app(DocumentSystemFields::class);

        return ['resident_name' => $resident->full_name, 'resident_address' => $resident->address,
            'resident_contact' => $resident->contact_number, ...$system->dates($date),
            '_document_issue_policy' => DocumentSystemFields::ISSUE_POLICY,
            'resident_age_reference_date' => $date, 'resident_age' => $system->age($birthdate, $date),
            'resident_first_name' => $resident->hasStructuredName() ? $resident->first_name : null,
            'resident_middle_name' => $resident->hasStructuredName() ? $resident->middle_name : null,
            'resident_last_name' => $resident->hasStructuredName() ? $resident->last_name : null,
            'resident_suffix' => $resident->hasStructuredName() ? $resident->suffix : null,
            'barangay_name' => 'Barangay Calayo', 'municipality_name' => 'Nasugbu', 'province_name' => 'Batangas',
            'resident_house_unit_number' => $demographics?->house_unit_number,
            'resident_birthdate' => $birthdate,
            'resident_civil_status' => $demographics?->civil_status,
            'resident_occupation' => $demographics?->occupation,
            'resident_address_street' => $demographics?->address_street,
            // Naka-save bilang text sa snapshot ng request, kaya hindi nagbabago ang lumang requests kapag ni-rename
            // ang sitio.
            'resident_address_zone_purok' => $demographics?->sitioLabel(),
            'resident_sitio' => $demographics?->sitioLabel()];
    }

    /** Mga kailangang profile field na wala pang laman. */
    public function missingRequiredProfileFields(?DocumentTemplate $template, array $profile): array
    {
        return ($template?->fields ?? collect())->filter(fn ($field) => $field->source === 'system'
            && ! in_array($field->field_name, DocumentField::OFFICE_FIELDS, true)
            && $field->is_required && blank($profile[$field->field_name] ?? null))
            ->pluck('label')->unique()->values()->all();
    }

    /** Vina-validate ang mga sagot ng resident. */
    public function validate(?DocumentTemplate $template, mixed $input, array $profile): array
    {
        $fields = $template?->fields ?? collect();
        $custom = $fields->where('source', 'custom');
        $answers = $input ?? [];
        if (! is_array($answers)) {
            throw ValidationException::withMessages(['document_answers' => 'Enter the document information using the fields shown.']);
        }
        foreach (array_keys($answers) as $id) {
            if (! $custom->contains(fn ($field) => (string) $field->id === (string) $id)) {
                throw ValidationException::withMessages(['document_answers' => 'Submit answers only for this service’s custom document fields. System information comes from your profile.']);
            }
        }
        $rules = [];
        $labels = [];
        foreach ($fields as $field) {
            // Pinupuno ang office fields (officials, prepared by) sa preview at finalization, hindi ng resident.
            if ($field->source === 'system' && in_array($field->field_name, DocumentField::OFFICE_FIELDS, true)) {
                continue;
            }
            $key = 'document_answers.'.$field->id;
            $labels[$key] = $field->label;
            $rules[$key] = ['bail', $field->is_required ? 'required' : 'nullable'];
            $metadata = $field->validation_rules ?? [];
            $rules[$key] = [...$rules[$key], ...match ($field->field_type) {
                DocumentFieldType::Text => ['string', 'max:'.($metadata['max_length'] ?? 1000)],
                DocumentFieldType::Number => ['numeric', 'between:'.($metadata['min'] ?? -1000000000).','.($metadata['max'] ?? 1000000000)],
                DocumentFieldType::Date => ['string', 'date_format:Y-m-d'],
                DocumentFieldType::Dropdown => ['string', 'max:100', Rule::in($field->options ?? [])],
            }];
            if ($field->source === 'system') {
                $answers[$field->id] = $profile[$field->field_name] ?? null;
            } elseif (is_string($answers[$field->id] ?? null)) {
                $answers[$field->id] = $field->field_type === DocumentFieldType::Text
                    ? \Illuminate\Support\Str::squish($answers[$field->id])
                    : trim($answers[$field->id]);
                if ($answers[$field->id] === '') {
                    $answers[$field->id] = null;
                }
            }
        }
        $validated = Validator::make(['document_answers' => $answers], $rules, [], $labels)->validate();

        // Kilalang custom inputs lang ang sine-save sa draft; laging sa server kinukuwenta ang system values.
        return $custom->mapWithKeys(fn ($field) => [$field->id => $validated['document_answers'][$field->id] ?? null])->all();
    }

    /** Sine-save ang mga sagot at snapshot sa request. */
    public function store(Reservation $reservation, ?DocumentTemplate $template, array $answers, array $profile, array &$storedPaths = []): void
    {
        if ($template && ! $template->matchesCurrentPdf()) {
            throw ValidationException::withMessages(['document' => 'The document configuration has changed. Restart your request.']);
        }
        $reservation->forceFill(['resident_snapshot' => $profile, 'document_template_snapshot' => $template ? [
            'id' => $template->id, 'version' => $template->version, 'source_revision' => $template->source_revision,
            'source_filename' => $template->source_filename,
            'source' => app(ReservationDocumentSource::class)->preserve($reservation, $storedPaths),
        ] : null])->save();
        foreach ($template?->fields ?? [] as $field) {
            $value = $field->source === 'system' ? ($profile[$field->field_name] ?? null) : ($answers[$field->id] ?? null);
            $reservation->documentAnswers()->create(['document_field_id' => $field->id,
                'field_snapshot' => [...$this->fieldSnapshot($field), 'positions' => $field->positions()->get()->map(fn ($position) => $position->only(['page_number', 'x_position', 'y_position', 'width', 'height', 'font_size', 'alignment', 'text_behavior']))->all()], 'answer' => $value === null ? null : (string) $value]);
        }
    }

    private function fieldSnapshot(DocumentField $field): array
    {
        return ['id' => $field->id, 'name' => $field->field_name, 'label' => $field->label,
            'type' => $field->field_type->value, 'source' => $field->source, 'required' => $field->is_required,
            'validation_rules' => $field->validation_rules, 'options' => $field->options, 'sort_order' => $field->sort_order];
    }
}
