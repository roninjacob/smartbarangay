<?php

namespace App\Support;

/** Partial display of contact details, so the Activity log and search never show a full email or phone number. */
final class Mask
{
    /** "juan@gmail.com" becomes "j***@gmail.com"; text without "@" keeps only its first character. */
    public static function email(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $at = strrpos($value, '@');
        $first = mb_substr($value, 0, 1);

        return $at === false || $at === 0 ? $first.'***' : $first.'***'.mb_substr($value, $at, 255);
    }

    /** "09171234567" becomes "09** *** 4567": the first two and the last four digits stay visible. */
    public static function phone(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (strlen($digits) < 7) {
            return $digits === '' ? '' : str_repeat('*', strlen($digits));
        }

        return substr($digits, 0, 2).'** *** '.substr($digits, -4);
    }
}
