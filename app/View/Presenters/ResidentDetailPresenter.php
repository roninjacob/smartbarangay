<?php

namespace App\View\Presenters;

use App\Models\User;

/** Display values for the Admin resident account page. It runs no queries (the profile and sitio are loaded). */
final class ResidentDetailPresenter
{
    public function __construct(private readonly User $resident) {}

    /** The sitio, or what the resident typed before sitios existed. */
    public function sitio(): string
    {
        $profile = $this->resident->profile;
        if ($profile?->sitio) {
            return $profile->sitio->name;
        }
        $typed = implode(', ', array_filter([$profile?->address_street, $profile?->address_zone_purok]));

        return 'Not set (typed: '.($typed !== '' ? $typed : 'none').')';
    }

    public function contact(): string
    {
        return $this->resident->contact_number ?: 'No contact number provided';
    }
}
