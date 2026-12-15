<?php

namespace App\View\Presenters;

use App\Enums\ResidencyCorrectionField;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\ResidentProfile;
use App\Models\Sitio;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Profile page (Admin and Resident): the header card and the sections that each save on their own.
 * Every section posts to the same profile update route with the same validation; the fields of the other
 * sections travel along as hidden stored values, so saving one section never changes another.
 * Residents without a structured name keep the single combined form (see combined()).
 */
class ProfilePresenter
{
    /**
     * @param  Collection<int, Sitio>  $sitioOptions
     * @param  list<ResidencyCorrectionField>  $corrections  what the office asked the resident to correct
     */
    public function __construct(
        private readonly User $user,
        private readonly ?ResidentProfile $profile,
        private readonly bool $sitioMode,
        private readonly Collection $sitioOptions,
        private readonly ?string $sitioName,
        private readonly bool $streetDuplicatesSitio = false,
        private readonly array $corrections = [],
    ) {}

    public function isResident(): bool
    {
        return $this->user->role === UserRole::Resident;
    }

    /** Legacy residents (no first/last name yet) complete all identity fields in one form. */
    public function combined(): bool
    {
        return $this->isResident() && ! $this->user->hasStructuredName();
    }

    public function header(): array
    {
        $status = $this->isResident() ? $this->user->residency_status : null;

        return [
            'name' => $this->user->name,
            'initial' => mb_strtoupper(mb_substr(trim((string) $this->user->name), 0, 1)) ?: '?',
            'email' => $this->user->email,
            'contact' => $this->filled($this->user->contact_number),
            'sitio' => $this->isResident() ? $this->sitioName : null,
            'role' => $this->isResident() ? 'Resident' : 'Admin',
            'residency' => $status ? ['label' => $status->label(), 'tone' => match ($status) {
                ResidencyStatus::Approved => 'ok',
                ResidencyStatus::Rejected => 'danger',
                default => 'warn',
            }, 'icon' => $status->icon()] : null,
        ];
    }

    /** @return list<string> Form fields to highlight while corrections are requested. */
    public function flaggedFields(): array
    {
        return array_merge(...array_map(fn (ResidencyCorrectionField $field) => $field->inputs(), $this->corrections));
    }

    /** An approved resident is warned that identity or address changes send residency back for review. */
    public function showsResetNote(): bool
    {
        return $this->isResident() && $this->user->residency_status === ResidencyStatus::Approved;
    }

    /** Personal, Address and Contact sections, each a separate form. */
    public function sections(): array
    {
        $groups = $this->isResident() ? $this->residentGroups() : $this->adminGroups();
        $sections = [];
        foreach ($groups as $key => $group) {
            $hidden = [];
            foreach ($groups as $otherKey => $other) {
                if ($otherKey !== $key) {
                    foreach ($other['fields'] as $field) {
                        $hidden[$field['name']] = $field['value'];
                    }
                }
            }
            $sections[] = [...$group, 'key' => $key, 'hidden' => $hidden];
        }

        return $sections;
    }

    private function residentGroups(): array
    {
        $address = [$this->field('house_unit_number', 'House / Unit number', false, 80, 'address-line1', $this->profile?->house_unit_number)];
        if ($this->sitioMode) {
            $address[] = $this->field('sitio_id', 'Sitio', true, null, null, $this->profile?->sitio_id, 'select');
            $address[] = [...$this->field('address_street', 'Street / landmark', false, 255, 'address-line2', $this->profile?->address_street),
                'hint' => $this->streetDuplicatesSitio ? 'Your sitio is already part of your address. You can leave Street / landmark blank.' : null];
        } else {
            $address[] = $this->field('address_street', 'Street / Sitio / Purok', true, 255, 'address-line2', $this->profile?->address_street);
            $address[] = $this->field('address_zone_purok', 'Additional zone / purok', false, 120, null, $this->profile?->address_zone_purok);
        }

        return [
            'personal' => ['title' => 'Personal information', 'icon' => 'users', 'save' => 'Save personal information',
                'description' => 'Your name and date of birth as written on your supporting documents.',
                'fields' => [
                    $this->field('first_name', 'First name', true, 80, 'given-name', $this->user->first_name),
                    $this->field('middle_name', 'Middle name', false, 80, 'additional-name', $this->user->middle_name),
                    $this->field('last_name', 'Last name', true, 80, 'family-name', $this->user->last_name),
                    $this->field('suffix', 'Suffix', false, 20, 'honorific-suffix', $this->user->suffix),
                    $this->field('birthdate', 'Date of birth', true, null, 'bday', $this->profile?->birthdate, 'date'),
                ]],
            'address' => ['title' => 'Address', 'icon' => 'pin', 'save' => 'Save address',
                'description' => 'Barangay Calayo, Nasugbu, Batangas is fixed; add your house and sitio.',
                'fields' => $address],
            'contact' => ['title' => 'Contact number', 'icon' => 'support', 'save' => 'Save contact number',
                'description' => 'The barangay office uses this number to reach you about your requests.',
                'fields' => [$this->field('contact_number', 'Contact number', true, 30, 'tel', $this->user->contact_number, 'tel')]],
        ];
    }

    private function adminGroups(): array
    {
        return [
            'personal' => ['title' => 'Personal information', 'icon' => 'users', 'save' => 'Save personal information',
                'description' => 'The name shown to residents and on your account.',
                'fields' => [$this->field('name', 'Full name', true, 255, 'name', $this->user->name)]],
            'address' => ['title' => 'Address', 'icon' => 'pin', 'save' => 'Save address',
                'description' => 'Used on documents that need your address.',
                'fields' => [$this->field('address', 'Full address for documents', false, 1000, 'street-address', $this->user->address, 'textarea')]],
            'contact' => ['title' => 'Contact number', 'icon' => 'support', 'save' => 'Save contact number',
                'description' => 'Philippine mobile or landline, for example 0917 123 4567.',
                'fields' => [$this->field('contact_number', 'Contact number', false, 30, 'tel', $this->user->contact_number, 'tel')]],
        ];
    }

    /** Sitio choices for the select, with retired sitios marked. */
    public function sitioOptions(): array
    {
        return $this->sitioOptions->map(fn ($sitio) => ['value' => (string) $sitio->id,
            'label' => $sitio->name.($sitio->is_active ? '' : ' (no longer offered)')])->all();
    }

    public function today(): string
    {
        return now('Asia/Manila')->toDateString();
    }

    private function field(string $name, string $label, bool $required, ?int $length, ?string $autocomplete, mixed $value, string $type = 'text'): array
    {
        $value = $value instanceof CarbonInterface ? $value->toDateString() : $value;

        return compact('name', 'label', 'required', 'length', 'autocomplete', 'type') + ['flagged' => in_array($name, $this->flaggedFields(), true),
            'value' => $value === null ? '' : (string) $value, 'hint' => null];
    }

    private function filled(?string $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
