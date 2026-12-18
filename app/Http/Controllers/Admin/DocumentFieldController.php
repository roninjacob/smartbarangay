<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentFieldType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveDocumentFieldRequest;
use App\Models\DocumentField;
use App\Models\Service;
use App\Services\DocumentSystemFields;
use App\Services\DocumentTemplateConfiguration;
use App\Services\ServiceSetupStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** CRUD ng certificate fields ng isang service. */
class DocumentFieldController extends Controller
{
    /** Pagpipilian ng klase ng field: icon at simpleng halimbawa ng bawat DocumentFieldType. */
    private const TYPES = [
        'text' => ['label' => 'Text', 'icon' => 'text', 'example' => 'Words, like a purpose', 'sample' => 'Employment'],
        'number' => ['label' => 'Number', 'icon' => 'hash', 'example' => 'A number, like years in the barangay', 'sample' => '5'],
        'date' => ['label' => 'Date', 'icon' => 'calendar', 'example' => 'A day picked from a calendar', 'sample' => '2026-11-12'],
        'dropdown' => ['label' => 'Dropdown', 'icon' => 'list', 'example' => 'One choice from a list you write', 'sample' => 'First choice'],
    ];

    /** Form para magdagdag ng field. */
    public function create(Service $service): View
    {
        return $this->form($service, new DocumentField(['source' => 'custom', 'field_type' => DocumentFieldType::Text, 'sort_order' => 0]));
    }

    /** Form para baguhin ang field. */
    public function edit(Service $service, string $documentField): View
    {
        $field = $service->dynamicDocumentTemplate()->firstOrFail()->fields()->with('positions')->findOrFail($documentField);

        return $this->form($service, $field);
    }

    private function form(Service $service, DocumentField $field): View
    {
        return view('admin.document-builder.field', [...DocumentTemplateController::shellData($service->name),
            'setup' => app(ServiceSetupStatus::class)->setup($service, 3),
            'service' => $service, 'template' => $service->dynamicDocumentTemplate()->firstOrFail(),
            'field' => $field, 'position' => $field->exists ? $field->positions->first() : null,
            'types' => self::TYPES, 'systemFields' => collect(DocumentSystemFields::mappingLabels($field))
                ->map(fn (string $label, string $name) => ['name' => $name, 'label' => $label, 'type' => DocumentField::SYSTEM_FIELDS[$name]])->values()]);
    }

    /** Sine-save ang bagong field. */
    public function store(SaveDocumentFieldRequest $request, Service $service, DocumentTemplateConfiguration $builder): RedirectResponse
    {
        return $this->save($request, $service, $builder);
    }

    /** Sine-save ang binagong field. */
    public function update(SaveDocumentFieldRequest $request, Service $service, string $documentField, DocumentTemplateConfiguration $builder): RedirectResponse
    {
        return $this->save($request, $service, $builder, $documentField);
    }

    private function save(SaveDocumentFieldRequest $request, Service $service, DocumentTemplateConfiguration $builder, ?string $id = null): RedirectResponse
    {
        $builder->mutate($service, $request->integer('version'), function ($template) use ($request, $id) {
            if ($request->boolean('has_position') && ! $template->matchesCurrentPdf()) {
                throw ValidationException::withMessages(['layout' => 'Reconfigure the current master before saving placements.']);
            }
            $field = $id ? $template->fields()->findOrFail($id) : $template->fields()->make();
            $field->fill($request->fieldData())->save();
            $position = $field->positions()->first();
            if ($request->boolean('has_position')) {
                $position ??= $field->positions()->make();
                $position->fill($request->validated('position'))->save();
            } elseif ($position) {
                $position->delete();
            }
        });

        return to_route('admin.services.document-configuration.index', $service)->with('status', 'Document field configuration saved.');
    }

    /** Binubura ang field. */
    public function destroy(Request $request, Service $service, string $documentField, DocumentTemplateConfiguration $builder): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1', 'max:2147483647']]);
        $builder->mutate($service, $data['version'], fn ($template) => $template->fields()->findOrFail($documentField)->delete());

        return to_route('admin.services.document-configuration.index', $service)->with('status', 'Field and its placement metadata deleted. The official PDF is unchanged.');
    }
}
