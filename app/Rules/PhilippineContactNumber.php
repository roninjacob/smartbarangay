<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Philippine mobile numbers and local or area-code landlines. */
class PhilippineContactNumber implements ValidationRule
{
    public static function normalize(string $value): string
    {
        $digits = preg_replace('/[\s().-]/u', '', $value);
        if (mb_strlen($value) <= 30 && preg_match('/\A(?:0|\+63)(9[0-9]{9})\z/', $digits, $match)) {
            return '0'.$match[1];
        }

        return $value;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[+0-9\\s().-]+$/', $value)) {
            $fail('Enter a valid Philippine mobile or landline number.');

            return;
        }

        $number = preg_replace('/[\\s().-]/', '', $value);

        if (! preg_match('/\A(?:(?:0|\+63)(?:9\d{9}|[1-8]\d{8,9})|[1-9]\d{6,7})\z/', $number)) {
            $fail('Enter a Philippine number such as 0917 123 4567 or +63 917 123 4567.');
        }
    }
}
