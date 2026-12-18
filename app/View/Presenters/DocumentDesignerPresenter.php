<?php

namespace App\View\Presenters;

use App\Models\DocumentField;
use App\Models\DocumentTemplate;
use App\Models\Service;
use App\Services\DocumentSystemFields;
use App\Support\CertificateTypography;
use Illuminate\Support\Collection;

/**
 * Ang ipinapakita ng layout designer at step 4 sample preview: toolbox fields na may sample values, naka-save na
 * placements (PDF points) at shared typography. Kailangang naka-load ang template at fields.positions; galing sa
 * DocumentSystemFields::samples() ang system samples, hindi sa totoong resident.
 */
final class DocumentDesignerPresenter
{
    /** Samples para sa custom answers, sa format na nakaprint sa certificate (Y-m-d ang naka-save na date). */
    public const CUSTOM_SAMPLES = ['text' => 'Employment', 'number' => '5', 'date' => '2026-11-12'];

    private readonly array $mappingLabels;

    public function __construct(private readonly Service $service, private readonly DocumentTemplate $template, private readonly array $systemSamples)
    {
        $this->mappingLabels = DocumentSystemFields::mappingLabels();
    }

    public function fields(): Collection
    {
        $fields = $this->template->fields->sortBy([['sort_order', 'asc'], ['id', 'asc']])->map(fn (DocumentField $field) => [
            'key' => 'field:'.$field->id, 'field_id' => $field->id, 'system_name' => null,
            'name' => $field->field_name, 'label' => $field->label, 'source' => $field->source,
            'type' => $field->field_type->value, 'options' => $field->options,
        ])->values();
        foreach ($this->mappingLabels as $name => $label) {
            if (! $this->template->fields->contains('field_name', $name)) {
                $fields->push(['key' => 'system:'.$name, 'field_id' => null, 'system_name' => $name,
                    'name' => $name, 'label' => $label, 'source' => 'system', 'type' => DocumentField::SYSTEM_FIELDS[$name], 'options' => null]);
            }
        }

        return $fields->map(fn (array $field) => [...$field, 'sample' => $this->sample($field)]);
    }

    public function placements(): Collection
    {
        return $this->template->fields->flatMap(fn (DocumentField $field) => $field->positions->map(fn ($position) => [
            'key' => 'field:'.$field->id,
            ...$position->only(['page_number', 'x_position', 'y_position', 'width', 'height', 'font_size', 'alignment', 'text_behavior']),
        ]))->values();
    }

    /** Toolbox groups sa simpleng salita. */
    public function groups(): array
    {
        $fields = $this->fields();

        return [
            ['title' => 'From the resident’s account', 'note' => 'Filled in automatically.',
                'fields' => $fields->where('source', 'system')->whereNotIn('name', DocumentField::OFFICE_FIELDS)->values()],
            ['title' => 'Barangay officials', 'note' => 'From Settings and the Admin who finalizes.',
                'fields' => $fields->where('source', 'system')->whereIn('name', DocumentField::OFFICE_FIELDS)->values()],
            ['title' => 'Answered by the resident', 'note' => 'Asked when they request this document.', 'fields' => $fields->where('source', 'custom')->values()],
        ];
    }

    public function data(): array
    {
        return [
            'fields' => $this->fields(), 'placements' => $this->placements(), 'version' => $this->template->version,
            'pdf_revision' => $this->template->source_revision,
            'pdf_url' => route('admin.services.document-layout.pdf', [$this->service, 'revision' => $this->template->source_revision]),
            'save_url' => route('admin.services.document-layout.update', $this->service),
            'typography' => CertificateTypography::forBrowser(),
        ];
    }

    public function placedCount(): int
    {
        return $this->placements()->count();
    }

    private function sample(array $field): string
    {
        if ($field['source'] === 'system') {
            return (string) ($this->systemSamples[$field['name']] ?? '');
        }

        return $field['type'] === 'dropdown' ? (string) ($field['options'][0] ?? 'Sample option') : self::CUSTOM_SAMPLES[$field['type']] ?? 'Sample';
    }
}
