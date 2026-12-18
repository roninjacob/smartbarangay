<?php

namespace App\Support;

/**
 * URL ng public asset na may ?v= galing sa modified time ng file, para makuha ng browser ang bagong logo o favicon.
 * Kapag wala o hindi mabasa ang file, v=1.
 */
final class VersionedAsset
{
    /** URL ng asset na may version. */
    public static function url(string $path): string
    {
        $file = public_path($path);
        $version = is_file($file) ? @filemtime($file) : false;

        return asset($path).'?v='.($version ?: 1);
    }
}
