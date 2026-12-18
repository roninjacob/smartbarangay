<?php

namespace App\View\Presenters;

use App\Models\User;

/** Display values ng resident account page ni admin. Walang query (naka-load na ang profile at sitio). */
final class ResidentDetailPresenter
{
    public function __construct(private readonly User $resident) {}

    /** Ang sitio, o ang tinype ng resident bago pa nagkaroon ng sitios. */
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
