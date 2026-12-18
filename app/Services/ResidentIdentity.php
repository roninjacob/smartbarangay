<?php

namespace App\Services;

use App\Models\ResidentProfile;
use App\Models\User;

/** Pangalan at address ng resident: pagbuo at pag-save. */
class ResidentIdentity
{
    public const NAME_FIELDS = ['first_name', 'middle_name', 'last_name', 'suffix'];

    public const PROFILE_FIELDS = ['birthdate', 'house_unit_number', 'address_street', 'address_zone_purok', 'sitio_id'];

    public const LOCALITY = 'Barangay Calayo, Nasugbu, Batangas';

    /** Buong pangalan galing sa first, middle, last at suffix. */
    public static function name(array $values): string
    {
        return implode(' ', array_filter(array_map(fn ($key) => preg_replace('/\s+/u', ' ', trim($values[$key] ?? '')), self::NAME_FIELDS), fn ($value) => $value !== ''));
    }

    /**
     * House/unit, street/landmark, sitio (o lumang zone/purok), tapos ang fixed na lugar. Hindi isinasama ang street na
     * inuulit lang ang sitio ("Sito. Hulo" na sitio "Hulo").
     */
    public static function address(ResidentProfile $profile): string
    {
        $sitio = $profile->sitioLabel();
        $street = $profile->sitio_id && self::streetDuplicatesSitio($profile->address_street, $sitio) ? null : $profile->address_street;

        return implode(', ', array_filter([$profile->house_unit_number, $street, $sitio, self::LOCALITY],
            fn ($value) => is_string($value) && trim($value) !== ''));
    }

    /**
     * True kapag ang street, tanggal ang "Sitio"/"Sito"/"Purok" at hindi pinapansin ang capital, spaces at bantas, ay
     * ang pangalan ng sitio.
     */
    public static function streetDuplicatesSitio(?string $street, ?string $sitio): bool
    {
        $key = fn (?string $value) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(
            preg_replace('/^\s*(sitio|sito|purok)\b\.?\s*/iu', '', (string) $value)));
        $streetKey = $key($street);

        return $streetKey !== '' && $streetKey === $key($sitio);
    }

    /** Validated na identity fields lang ang pinupuno. Tawagin sa loob ng naka-lock na profile transaction. */
    public function fill(User $user, ResidentProfile $profile, array $values): void
    {
        $user->forceFill(array_replace(array_fill_keys(self::NAME_FIELDS, null), array_intersect_key($values, array_flip(self::NAME_FIELDS))));
        $user->name = self::name($user->only(self::NAME_FIELDS));
        $user->contact_number = $values['contact_number'];
        $profile->forceFill(array_intersect_key($values, array_flip(self::PROFILE_FIELDS)));
        $user->address = self::address($profile);
    }
}
