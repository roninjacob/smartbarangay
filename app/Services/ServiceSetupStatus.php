<?php

namespace App\Services;

use App\Models\Service;
use App\View\Presenters\ServiceSetupPresenter;
use Illuminate\Validation\ValidationException;

/**
 * Ano na ang meron sa setup ng service, galing sa naka-save na data: fee, requirements at certificate na kusang
 * pinupuno ng details ng resident. Report lang ito; hindi hinaharangan ang pag-activate ng service, kaya warning lang
 * ang ipinapakita ng pages.
 */
class ServiceSetupStatus
{
    /** Guided setup para sa isang step ng service, naka-load na ang kailangan. */
    public function setup(Service $service, int $step): ServiceSetupPresenter
    {
        $service->loadMissing(['documentTemplate', 'dynamicDocumentTemplate.fields'])->loadCount('serviceRequirements');

        return new ServiceSetupPresenter($service, $this->for($service), $step);
    }

    /**
     * Kailangang naka-load ang documentTemplate, dynamicDocumentTemplate at service_requirements_count. Ang `officials`
     * ay listahan ng officials na nakaprint sa certificate pero wala pa sa Settings (warning lang).
     *
     * @return array{fee: bool, requirements: int, pdf: bool, document: 'ready'|'inactive'|'missing'|'attention', officials: list<string>, workflow: string}
     */
    public function for(Service $service): array
    {
        try {
            $document = app(ReservationDocumentInformation::class)->configuration($service) ? 'ready'
                : ($service->dynamicDocumentTemplate ? 'inactive' : 'missing');
        } catch (ValidationException) {
            $document = 'attention';
        }

        return [
            'fee' => $service->fee_amount !== null,
            'requirements' => (int) $service->service_requirements_count,
            'pdf' => $service->documentTemplate !== null,
            'document' => $document,
            'officials' => app(DocumentSystemFields::class)
                ->missingOfficials($service->dynamicDocumentTemplate?->fields->pluck('field_name')->all() ?? []),
            // Existing na wording kung paano hinahanda ang certificates.
            'workflow' => match (true) {
                $document === 'attention' => 'Setup needs attention',
                $service->fee_amount === null => 'Fee setup required',
                $document === 'ready' => 'Dynamic printing ready',
                default => 'Manual processing',
            },
        ];
    }
}
