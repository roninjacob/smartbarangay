<?php

namespace App\Rules;

use App\Models\Sitio;
use App\Services\ResidentIdentity;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Shared na validation rules ng pangalan, birthdate, sitio at address ng resident. */
class ResidentIdentityRules
{
    /** True kapag may kahit isang active na sitio; dropdown ng sitio ang gagamitin ng form. */
    public static function sitioMode(): bool
    {
        return Sitio::where('is_active', true)->exists();
    }

    /**
     * @param  int|null  $currentSitioId  the resident's saved sitio; it stays valid even after it is deactivated
     */
    public static function rules(?int $currentSitioId = null): array
    {
        $name = ['string', 'regex:/\A[\p{L}][\p{L}\p{M} .\x{2019}\x{0027}-]*\z/u', 'max:80'];
        $sitio = Rule::exists('sitios', 'id')->where(fn ($query) => $query->where('is_active', true)
            ->when($currentSitioId, fn ($query) => $query->orWhere('id', $currentSitioId)));
        $sitioMode = self::sitioMode();

        return [
            'sitio_id' => [$sitioMode ? 'required' : 'nullable', 'integer', $sitio],
            'address_street' => [$sitioMode ? 'nullable' : 'required', 'string', 'max:255'],
            ...self::baseRules($name),
        ];
    }

    private static function baseRules(array $name): array
    {
        return [
            'first_name' => ['required', ...$name], 'middle_name' => ['nullable', ...$name],
            'last_name' => ['required', ...$name],
            'suffix' => ['nullable', 'string', 'max:20', 'regex:/\A[\p{L}\p{N}][\p{L}\p{N} .\x{0027}-]*\z/u'],
            'birthdate' => ['required', 'string', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'contact_number' => ['required', 'string', 'max:30', new PhilippineContactNumber],
            'house_unit_number' => ['nullable', 'string', 'max:80'],
            'address_zone_purok' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** Chine-check na hindi sobra ang haba ng buong pangalan at address. */
    public static function validateLength(Validator $validator): void
    {
        if ($validator->errors()->isEmpty() && mb_strlen(ResidentIdentity::name($validator->getData())) > 255) {
            $validator->errors()->add('first_name', 'The combined full name must not exceed 255 characters.');
        }
    }

    public static function normalize(array $values, ?string $savedContact = null): array
    {
        foreach ($values as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            if ($key === 'contact_number' && $value !== $savedContact) {
                $values[$key] = PhilippineContactNumber::normalize($value);
            } elseif (in_array($key, ['name', 'address', ...ResidentIdentity::NAME_FIELDS, ...ResidentIdentity::PROFILE_FIELDS], true)) {
                $clean = \Illuminate\Support\Str::squish($value);
                $values[$key] = $clean === '' ? null : $clean;
            }
        }

        return $values;
    }
}
