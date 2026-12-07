<?php

namespace App\Support;

/**
 * How one field's text is fitted into its box: shrink in steps until every line fits, wrap by words (then by
 * letters), and place each line's baseline. resources/js/certificate-text-layout.js is the same algorithm for
 * the designer; tests/fixtures/certificate-text-layout.json is checked against both.
 *
 * $measure is fn (string $text, float $size): float, the text width in points at that size.
 */
final class CertificateTextLayout
{
    // Whitespace as PCRE matches \s without Unicode properties; the JavaScript copy uses the same set.
    private const SPACE = '[\t\n\x0B\f\r ]';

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

    /** Left offset of a line inside its box. */
    public static function offset(float $lineWidth, float $boxWidth, string $alignment): float
    {
        return match ($alignment) {
            'center' => ($boxWidth - $lineWidth) / 2,
            'right' => $boxWidth - $lineWidth,
            default => 0,
        };
    }

    /** Baseline of line $index: the full line height stays inside the saved top-left box. */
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
