<?php

namespace App\Support;

/** Tinatago ang bahagi ng contact details para hindi buo ang email o number sa Activity log at search. */
final class Mask
{
    /** "juan@gmail.com" ay nagiging "j***@gmail.com"; kapag walang "@", unang letra lang ang natitira. */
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

    /** "09171234567" ay nagiging "09** *** 4567": unang dalawa at huling apat na digit lang ang kita. */
    public static function phone(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (strlen($digits) < 7) {
            return $digits === '' ? '' : str_repeat('*', strlen($digits));
        }

        return substr($digits, 0, 2).'** *** '.substr($digits, -4);
    }
}
