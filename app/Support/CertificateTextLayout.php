<?php

namespace App\Support;

/**
 * Paano pinagkakasya ang text ng isang field sa box nito: pinapaliit nang paunti-unti hanggang magkasya, hinahati sa
 * salita (o letra), tapos inilalagay ang baseline ng bawat linya. Pareho ito sa resources/js/certificate-text-layout.js
 * para sa designer; parehong chine-check ng tests/fixtures/certificate-text-layout.json. Ang $measure ay fn (string
 * $text, float $size): float, ang lapad ng text sa points.
 */
final class CertificateTextLayout
{
    // Whitespace na tugma sa \s ng PCRE na walang Unicode; ganito rin sa JavaScript.
    private const SPACE = '[\t\n\x0B\f\r ]';

    /** Nililinis ang text bago i-layout (spaces at line breaks). */
    public static function clean(string $text): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    }

    /** @return array{size: float, lines: list<string>, fits: bool} */
    public static function fit(string $text, float $width, float $height, float $size, string $behavior, callable $measure): array
    {
        $font = min(CertificateTypography::MAX_SIZE, max(CertificateTypography::MIN_SIZE, $size));
        $wrap = $behavior === 'wrap';
        do {
            $lines = $wrap ? self::lines($text, $width, $font, $measure) : [preg_replace('/'.self::SPACE.'+/u', ' ', $text)];
            $fits = count($lines) * $font * CertificateTypography::LINE_HEIGHT <= $height
                && max(array_map(fn ($line) => $measure($line, $font), $lines)) <= $width;
            if ($fits) {
                return ['size' => $font, 'lines' => $lines, 'fits' => true];
            }
            $font -= CertificateTypography::SHRINK_STEP;
        } while ($font >= CertificateTypography::MIN_SIZE);

        return ['size' => $font, 'lines' => $lines, 'fits' => false];
    }

    /** Layo ng linya mula sa kaliwa ng box. */
    public static function offset(float $lineWidth, float $boxWidth, string $alignment): float
    {
        return match ($alignment) {
            'center' => ($boxWidth - $lineWidth) / 2,
            'right' => $boxWidth - $lineWidth,
            default => 0,
        };
    }

    /** Baseline ng linya $index: buong taas ng linya ay nasa loob ng naka-save na box. */
    public static function baseline(float $top, float $size, int $index): float
    {
        return $top + $size + $index * $size * CertificateTypography::LINE_HEIGHT;
    }

    private static function lines(string $text, float $width, float $font, callable $measure): array
    {
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $paragraph) {
            $line = '';
            foreach (preg_split('/'.self::SPACE.'+/u', trim($paragraph)) as $word) {
                $candidate = $line === '' ? $word : $line.' '.$word;
                if ($measure($candidate, $font) <= $width) {
                    $line = $candidate;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                foreach (mb_str_split($word) as $letter) {
                    if ($line !== '' && $measure($line.$letter, $font) > $width) {
                        $lines[] = $line;
                        $line = '';
                    }
                    $line .= $letter;
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }
}
