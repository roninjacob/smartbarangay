<?php

namespace App\View\Presenters;

use App\Models\Sitio;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Settings > Sitios: one row per sitio (resident count and its bar, whether it can be deleted and why not, the rename note),
 * the list summary and which dialog to reopen after a failed save. Expects resident_profiles_count loaded.
 */
final class SitioListPresenter
{
    /** @param Collection<int, Sitio> $sitios */
    public function __construct(private readonly Collection $sitios, private readonly array $totals, private readonly ?string $failedForm) {}

    public function rows(): Collection
    {
        $most = max(1, (int) $this->sitios->max('resident_profiles_count'));

        return $this->sitios->map(function (Sitio $sitio) use ($most) {
            $count = (int) $sitio->resident_profiles_count;
            $residents = $count.' '.Str::plural('resident', $count);

            return [
                'sitio' => $sitio, 'residents' => $residents, 'share' => (int) round($count / $most * 100), 'deletable' => $count === 0,
                'deleteHint' => 'Used by '.$residents.' — deactivate instead',
                'renameNote' => $count === 0 ? 'No resident uses this sitio yet.'
                    : 'This updates the address of '.$residents.'. Existing requests and certificates keep their original address.',
            ];
        });
    }

    public function summary(): string
    {
        return number_format($this->totals['all']).' '.Str::plural('sitio', $this->totals['all'])
            .' · '.number_format($this->totals['active']).' active';
    }

    /** "add" or "rename-{id}" when that dialog's save failed validation, so it opens again with the message. */
    public function reopen(): ?string
    {
        return $this->failedForm;
    }
}
