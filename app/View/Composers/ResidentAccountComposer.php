<?php

namespace App\View\Composers;

use App\Models\Sitio;
use App\Rules\ResidentIdentityRules;
use App\Services\ResidentIdentity;
use Illuminate\View\View;

/** Data para sa resident account partials: residency banner, sitio note at identity fields. */
class ResidentAccountComposer
{
    /** Data ng residency banner. */
    public function residencyStatus(View $view): void
    {
        $view->with('residencyReview', $view->getData()['resident']->latestResidencyReview());
    }

    /** Note tungkol sa sitio ng resident. */
    public function sitioNote(View $view): void
    {
        $view->with('needsSitio', $view->getData()['resident']->needsSitio());
    }

    /** Kapag may active na sitios, pinipili ang zone sa listahan ni admin; kung wala, naiiwan ang typed fields. */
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
