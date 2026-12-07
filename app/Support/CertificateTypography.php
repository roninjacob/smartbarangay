<?php

namespace App\Support;

/**
 * The one source for how certificate text looks: typeface, unit, line height and the shrink-to-fit rule.
 * The final PDF (FinalCertificatePdf), the designer and the review preview all read these values, so what an
 * Admin sees while designing is what prints. Positions are PDF points (1 pt = 1/72 in, about 0.353 mm).
 */
final class CertificateTypography
{
    public const UNIT = 'pt';

    public const LINE_HEIGHT = 1.2;

    public const MIN_SIZE = 4.0;

    public const MAX_SIZE = 72.0;

    public const SHRINK_STEP = 0.25;

    public const MM_PER_POINT = 25.4 / 72;

    /**
     * Bundled, open-licensed typefaces (DejaVu fonts, Bitstream Vera licence; see resources/fonts/certificate).
     * Both cover Filipino text (ñ, Ñ and accented vowels). The PDF reads the copy shipped with tFPDF; the browser
     * loads the identical copy in resources/fonts/certificate (a test compares their hashes).
     * pdf_family must stay stable: tFPDF caches each font's metrics with the family it was first added under
     * ("DejaVu" is the name the sans font has always used, so existing caches keep working).
     */
    public const TYPEFACES = [
        'serif' => ['label' => 'DejaVu Serif Condensed', 'note' => 'Formal serif for official text',
            'file' => 'DejaVuSerifCondensed.ttf', 'pdf_family' => 'CertificateSerif', 'css_family' => 'SB Certificate Serif'],
        'sans' => ['label' => 'DejaVu Sans Condensed', 'note' => 'Clean sans (the typeface used before)',
            'file' => 'DejaVuSansCondensed.ttf', 'pdf_family' => 'DejaVu', 'css_family' => 'SB Certificate Sans'],
    ];

    public static function key(): string
    {
        $key = config('certificate.typeface');

        return is_string($key) && isset(self::TYPEFACES[$key]) ? $key : 'serif';
    }

    public static function typeface(): array
    {
        return self::TYPEFACES[self::key()];
    }

    /** Absolute path of the TTF the PDF renderer embeds. */
    public static function pdfFontPath(?string $key = null): string
    {
        return base_path('vendor/setasign/tfpdf/font/unifont/'.self::TYPEFACES[$key ?? self::key()]['file']);
    }

    /** Absolute path of the identical TTF the browser loads (bundled by Vite through document-designer.css). */
    public static function browserFontPath(?string $key = null): string
    {
        return resource_path('fonts/certificate/'.self::TYPEFACES[$key ?? self::key()]['file']);
    }

    /** Part of the preview fingerprint: a typeface change makes older previews stale instead of mismatching. */
    public static function renderer(): string
    {
        return 'canonical-'.self::key().'-4pt-v2';
    }

    /** The values the designer and the review preview use; FinalCertificatePdf uses the same constants. */
    public static function forBrowser(): array
    {
        $typeface = self::typeface();

        return ['typeface' => self::key(), 'label' => $typeface['label'], 'family' => $typeface['css_family'],
            'unit' => self::UNIT, 'line_height' => self::LINE_HEIGHT, 'min_size' => self::MIN_SIZE,
            'max_size' => self::MAX_SIZE, 'shrink_step' => self::SHRINK_STEP, 'mm_per_point' => self::MM_PER_POINT];
    }
}
