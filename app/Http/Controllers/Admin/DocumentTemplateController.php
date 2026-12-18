<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveDocumentTemplateRequest;
use App\Models\Service;
use App\Services\CertificatePreview;
use App\Services\ConfigurationAudit;
use App\Services\DocumentTemplateConfiguration;
use App\Services\ReservationDocumentInformation;
use App\Services\ServiceSetupStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Setup ng certificate ng service (step 3 ng Service setup). */
class DocumentTemplateController extends Controller
{
    /** Ipinapakita ang mga field at status ng certificate setup. */
    public function index(Service $service, CertificatePreview $pdf, ServiceSetupStatus $setup): View
    {
        $template = $service->dynamicDocumentTemplate()->with(['creator', 'fields.positions'])->first();

        $readiness = 'Configuration inactive. Review fields and layout before activating.';
        if ($template?->is_active) {
            try {
                app(ReservationDocumentInformation::class)->configuration($service);
                $readiness = 'Ready for new document requests.';
            } catch (ValidationException) {
                $readiness = 'Document setup unavailable. Review the current master, fields and layout before accepting new requests.';
            }
        }

        return view('admin.document-builder.index', [...self::shellData($service->name),
            'setup' => $setup->setup($service, 3), 'service' => $service, 'template' => $template, 'readiness' => $readiness,
            'fields' => $template?->fields->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values() ?? collect(),
            'pdfAvailable' => $pdf->service($service)['kind'] === 'pdf', 'editRevision' => app(ConfigurationAudit::class)->revision($service)]);
    }

    /** Ginagawa ang certificate setup ng service. */
    public function store(SaveDocumentTemplateRequest $request, Service $service, DocumentTemplateConfiguration $builder): RedirectResponse
    {
        $builder->create($service, $request->validated(), $request->user()->id);

        return to_route('admin.services.document-configuration.index', $service)->with('status', 'Document configuration created. The official PDF is unchanged.');
    }

    /** Sine-save ang binagong setup. */
    public function update(SaveDocumentTemplateRequest $request, Service $service, DocumentTemplateConfiguration $builder): RedirectResponse
    {
        if ($request->boolean('reconfigure')) {
            $builder->reconfigure($service, $request->validated());

            return to_route('admin.services.document-configuration.index', $service)->with('status', 'Current master selected. Fields were retained and old placements cleared. Review the layout before activating.');
        }
        $builder->mutate($service, $request->integer('version'), function ($template) use ($request) {
            if ($request->boolean('is_active') && ! $template->matchesCurrentPdf()) {
                throw ValidationException::withMessages(['template' => 'Reconfigure against the current master before activating.']);
            }
            $template->fill($request->safe()->only('is_active'));
        });

        return to_route('admin.services.document-configuration.index', $service)->with('status', 'Configuration status updated.');
    }

    /** Data ng page shell (title at navigation). */
    public static function shellData(string $heading): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'Services & documents'];
    }
}
