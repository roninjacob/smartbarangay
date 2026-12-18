<?php

namespace App\Support;

/**
 * Iisang source ng itsura ng text sa certificate: typeface, unit, line height at shrink-to-fit. Ito ang binabasa ng
 * final PDF (FinalCertificatePdf), ng designer at ng preview, kaya kung ano ang nakikita ni admin habang nagde-design,
 * iyon ang napi-print. PDF points ang positions (1 pt = 1/72 in, mga 0.353 mm).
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
     * Kasamang open-licensed na fonts (DejaVu, Bitstream Vera licence; nasa resources/fonts/certificate). Kaya nila ang
     * Filipino text (ñ, Ñ at may accent). Ang PDF ay gumagamit ng kopya sa tFPDF, ang browser naman sa
     * resources/fonts/certificate (may test na naghahambing ng hash). Huwag palitan ang pdf_family: naka-cache sa tFPDF
     * ang metrics ayon sa family name ("DejaVu" ang dating pangalan ng sans), kaya gagana pa rin ang lumang cache.
     */
    public const TYPEFACES = [
        'serif' => ['label' => 'DejaVu Serif Condensed', 'note' => 'Formal serif for official text',
            'file' => 'DejaVuSerifCondensed.ttf', 'pdf_family' => 'CertificateSerif', 'css_family' => 'SB Certificate Serif'],
        'sans' => ['label' => 'DejaVu Sans Condensed', 'note' => 'Clean sans (the typeface used before)',
            'file' => 'DejaVuSansCondensed.ttf', 'pdf_family' => 'DejaVu', 'css_family' => 'SB Certificate Sans'],
    ];

    /** Key ng typeface na naka-set sa config. */
    public static function key(): string
    {
        $key = config('certificate.typeface');

        return is_string($key) && isset(self::TYPEFACES[$key]) ? $key : 'serif';
    }

    /** Detalye ng typeface na gagamitin (file at family). */
    public static function typeface(): array
    {
        return self::TYPEFACES[self::key()];
    }

    /** Buong path ng TTF na ine-embed ng PDF. */
    public static function pdfFontPath(?string $key = null): string
    {
        return base_path('vendor/setasign/tfpdf/font/unifont/'.self::TYPEFACES[$key ?? self::key()]['file']);
    }

    /** Buong path ng kaparehong TTF na niloload ng browser (bina-bundle ng Vite sa document-designer.css). */
    public static function browserFontPath(?string $key = null): string
    {
        return resource_path('fonts/certificate/'.self::TYPEFACES[$key ?? self::key()]['file']);
    }

    /** Kasama sa fingerprint ng preview: kapag pinalitan ang typeface, luma na ang mga dating preview. */
    public static function renderer(): string
    {
        return 'canonical-'.self::key().'-4pt-v2';
    }

    /** Values na ginagamit ng designer at preview; pareho ang constants sa FinalCertificatePdf. */
    public static function forBrowser(): array
    {
        $typeface = self::typeface();

        return ['typeface' => self::key(), 'label' => $typeface['label'], 'family' => $typeface['css_family'],
            'unit' => self::UNIT, 'line_height' => self::LINE_HEIGHT, 'min_size' => self::MIN_SIZE,
            'max_size' => self::MAX_SIZE, 'shrink_step' => self::SHRINK_STEP, 'mm_per_point' => self::MM_PER_POINT];
    }
}
