<?php

namespace App\View\Composers;

use App\Models\Sitio;
use App\Rules\ResidentIdentityRules;
use App\Services\ResidentIdentity;
use Illuminate\View\View;

/** Data for the resident account partials: residency banner, sitio note and identity fields. */
class ResidentAccountComposer
{
    public function residencyStatus(View $view): void
    {
        $view->with('residencyReview', $view->getData()['resident']->latestResidencyReview());
    }

    public function sitioNote(View $view): void
    {
        $view->with('needsSitio', $view->getData()['resident']->needsSitio());
    }

    /** With active sitios the zone is chosen from the admin list; without them the typed fields stay. */
    public function identityFields(View $view): void
    {
        $profile = $view->getData()['identityProfile'] ?? null;
        $currentSitioId = $profile?->sitio_id;
        $sitioMode = ResidentIdentityRules::sitioMode();

        $view->with([
            'sitioMode' => $sitioMode,
            'streetDuplicatesSitio' => $currentSitioId && ResidentIdentity::streetDuplicatesSitio($profile->address_street, $profile->sitioLabel()),
            'currentSitioId' => $currentSitioId,
            'sitioOptions' => $sitioMode ? Sitio::selectableFor($currentSitioId)->get(['id', 'name', 'is_active']) : collect(),
        ]);
    }
}
