<?php

namespace App\Support;

/** CSV cells that a spreadsheet would run as a formula get a leading single quote, so they open as plain text. */
final class SpreadsheetCell
{
    public static function text(?string $value): string
    {
        $value ??= '';

        // Whitespace/control characters may conceal a spreadsheet formula starter.
        return preg_match('/\A[\s\p{Z}\p{C}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value)
            || preg_match('/\A[\t\r\n]/', $value) ? "'".$value : $value;
    }
}
