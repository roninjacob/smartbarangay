<?php

namespace App\Services;

use App\Models\Service;
use App\View\Presenters\ServiceSetupPresenter;
use Illuminate\Validation\ValidationException;

/**
 * What a service's setup has, read from its saved data: a fee, requirements and a certificate the resident's
 * details fill in automatically. It reports only; activating a service keeps its existing rules (none of these
 * items blocks it), so the pages show a warning instead.
 */
class ServiceSetupStatus
{
    /** The guided setup for one step of an existing service, with what it needs loaded. */
    public function setup(Service $service, int $step): ServiceSetupPresenter
    {
        $service->loadMissing(['documentTemplate', 'dynamicDocumentTemplate.fields'])->loadCount('serviceRequirements');

        return new ServiceSetupPresenter($service, $this->for($service), $step);
    }

    /**
     * Expects the service with documentTemplate, dynamicDocumentTemplate and service_requirements_count loaded.
     *
     * `officials` lists the officials' names the certificate prints that Settings has not set yet (a warning only).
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
            // The existing wording for how certificates are prepared.
            'workflow' => match (true) {
                $document === 'attention' => 'Setup needs attention',
                $service->fee_amount === null => 'Fee setup required',
                $document === 'ready' => 'Dynamic printing ready',
                default => 'Manual processing',
            },
        ];
    }
}
