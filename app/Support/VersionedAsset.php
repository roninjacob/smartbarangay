<?php

namespace App\Support;

/**
 * Public asset URL with a ?v= version taken from the file's modification time, so browsers fetch a
 * replaced logo or favicon instead of a cached copy. A missing or unreadable file falls back to v=1.
 */
final class VersionedAsset
{
    public static function url(string $path): string
    {
        $file = public_path($path);
        $version = is_file($file) ? @filemtime($file) : false;

        return asset($path).'?v='.($version ?: 1);
    }
}
