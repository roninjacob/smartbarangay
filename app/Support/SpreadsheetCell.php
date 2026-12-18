<?php

namespace App\Support;

/**
 * Ang CSV cell na tatakbo bilang formula sa spreadsheet ay nilalagyan ng single quote sa unahan, para plain text lang.
 */
final class SpreadsheetCell
{
    /** Ibinabalik ang ligtas na value ng cell. */
    public static function text(?string $value): string
    {
        $value ??= '';

        // Puwedeng may nakatagong formula sa likod ng spaces o control characters.
        return preg_match('/\A[\s\p{Z}\p{C}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value)
            || preg_match('/\A[\t\r\n]/', $value) ? "'".$value : $value;
    }
}
