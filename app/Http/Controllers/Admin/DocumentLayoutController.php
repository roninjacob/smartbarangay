<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveDocumentLayoutRequest;
use App\Models\DocumentField;
use App\Models\DocumentTemplate;
use App\Models\Service;
use App\Services\CertificatePreview;
use App\Services\DocumentLayout;
use App\Services\DocumentSystemFields;
use App\Services\DocumentTemplateConfiguration;
use App\Services\ServiceSetupStatus;
use App\View\Presenters\DocumentDesignerPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Designer ng certificate: kung saan ilalagay ang bawat field sa PDF. */
class DocumentLayoutController extends Controller
{
    /** Binubuksan ang designer. */
    public function edit(Service $service, CertificatePreview $pdf, ServiceSetupStatus $setup): View
    {
        $template = $service->dynamicDocumentTemplate()->with('fields.positions')->firstOrFail();
        $designer = new DocumentDesignerPresenter($service, $template, app(DocumentSystemFields::class)->samples());

        return view('admin.document-builder.designer', [...DocumentTemplateController::shellData($service->name),
            'setup' => $setup->setup($service, 3), 'service' => $service, 'template' => $template,
            'available' => $template->matchesCurrentPdf() && $pdf->service($service)['kind'] === 'pdf',
            'designer' => $designer->data(), 'designerPanels' => $designer]);
    }

    /** Ibinibigay ang official PDF na background ng designer. */
    public function pdf(Request $request, Service $service): StreamedResponse
    {
        return DB::transaction(function () use ($request, $service) {
            $locked = Service::lockForUpdate()->findOrFail($service->id);
            $template = $locked->dynamicDocumentTemplate()->firstOrFail();
            abort_unless(is_string($request->query('revision')) && hash_equals($template->source_revision, $request->query('revision'))
                && $template->matchesCurrentPdf(), 404);

            return app(ServiceDocumentTemplateController::class)->preview($locked);
        });
    }

    /** Sine-save ang layout (JSON) galing sa designer. */
    public function update(SaveDocumentLayoutRequest $request, Service $service, DocumentTemplateConfiguration $builder): JsonResponse
    {
        $data = $request->validated();
        $builder->mutate($service, (int) $data['version'], function (DocumentTemplate $template) use ($data) {
            if (! hash_equals($template->source_revision, $data['pdf_revision']) || ! $template->matchesCurrentPdf()
                || app(CertificatePreview::class)->service($template->service)['kind'] !== 'pdf') {
                throw ValidationException::withMessages(['layout' => 'The official PDF has changed or is unavailable. Reload the configuration before designing its layout.']);
            }
            // Dito dinadaan ang bawat field; kapag may hindi nahanap, hindi sine-save ang buong layout.
            app(DocumentLayout::class)->validate(Storage::disk('local')->path($template->service->documentTemplate->stored_path), $data['placements']);
            $placements = [];
            $labels = DocumentSystemFields::mappingLabels();
            foreach ($data['placements'] as $position) {
                $id = $position['field_id'] ?? null;
                $name = $position['system_name'] ?? null;
                if ((bool) $id === (bool) $name) {
                    throw ValidationException::withMessages(['layout' => 'Choose a field from this document’s toolbox.']);
                }
                if ($id) {
                    $field = $template->fields()->find($id);
                    if (! $field) {
                        throw ValidationException::withMessages(['layout' => 'A selected field does not belong to this document. Reload the designer.']);
                    }
                } else {
                    $field = $template->fields()->firstOrCreate(['field_name' => $name], [
                        'label' => $labels[$name] ?? DocumentField::SYSTEM_LABELS[$name], 'source' => 'system', 'field_type' => DocumentField::SYSTEM_FIELDS[$name],
                        'is_required' => false, 'sort_order' => 0,
                    ]);
                    if ($field->source !== 'system') {
                        throw ValidationException::withMessages(['layout' => 'This system field name is unavailable.']);
                    }
                }
                unset($position['field_id'], $position['system_name']);
                $placements[] = [$field, $position];
            }
            foreach ($template->fields()->get() as $field) {
                $field->positions()->delete();
            }
            foreach ($placements as [$field, $position]) {
                $field->positions()->create($position);
            }
        });

        // Ibinabalik ang bagong version para sa susunod na save ng layout.
        return response()->json(['message' => 'Document layout saved.', 'version' => (int) $data['version'] + 1]);
    }
}
