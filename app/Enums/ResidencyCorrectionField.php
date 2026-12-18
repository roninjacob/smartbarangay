<?php

namespace App\Enums;

/** Mga ipinapaayos ng office sa resident. Naka-save kasama ng residency review; hina-highlight din sa profile form. */
enum ResidencyCorrectionField: string
{
    case FullName = 'full_name';
    case Birthdate = 'birthdate';
    case Address = 'address';
    case Sitio = 'sitio';
    case ContactNumber = 'contact_number';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::FullName => 'Full name',
            self::Birthdate => 'Birthdate',
            self::Address => 'Address / house / zone',
            self::Sitio => 'Sitio',
            self::ContactNumber => 'Contact number',
            self::Other => 'Other (see the message)',
        };
    }

    /** @return list<string> Profile form fields to highlight. */
    public function inputs(): array
    {
        return match ($this) {
            self::FullName => ['first_name', 'middle_name', 'last_name', 'suffix', 'name'],
            self::Birthdate => ['birthdate'],
            self::Address => ['house_unit_number', 'address_street', 'address_zone_purok', 'address'],
            self::Sitio => ['sitio_id'],
            self::ContactNumber => ['contact_number'],
            self::Other => [],
        };
    }

    /**
     * Mga kilalang field sa naka-save na listahan, ayon sa pagkakasunod sa page.
     *
     * @return list<self>
     */
    public static function fromValues(?array $values): array
    {
        return array_values(array_filter(self::cases(), fn (self $field) => in_array($field->value, $values ?? [], true)));
    }
}
