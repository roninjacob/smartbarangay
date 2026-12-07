<?php

namespace Tests\Unit;

use App\Services\FinalCertificatePdf;
use App\Support\CertificateTextLayout;
use App\Support\CertificateTypography;
use Smalot\PdfParser\Parser;
use Tests\Support\CertificatePdf;
use Tests\TestCase;

/** Prompt 06C: the designer and the final PDF share one layout and font source, so they cannot drift. */
class CertificateTypographyTest extends TestCase
{
    public function test_the_php_layout_matches_the_shared_fixture_the_javascript_layout_also_uses(): void
    {
        $fixture = json_decode(file_get_contents(base_path('tests/fixtures/certificate-text-layout.json')), true, flags: JSON_THROW_ON_ERROR);
        $measure = fn (string $text, float $size): float => mb_strlen($text) * $size * 0.5;
        foreach ($fixture['cases'] as $case) {
            $result = CertificateTextLayout::fit(CertificateTextLayout::clean($case['text']), $case['width'], $case['height'], $case['size'], $case['behavior'], $measure);
            $this->assertEquals($case['expected'], $result, $case['name']);
        }
        foreach ($fixture['offsets'] as $case) {
            $this->assertEquals($case['expected'], CertificateTextLayout::offset($case['line'], $case['box'], $case['alignment']));
        }
        foreach ($fixture['baselines'] as $case) {
            $this->assertEquals($case['expected'], CertificateTextLayout::baseline($case['top'], $case['size'], $case['index']));
        }
    }

    public function test_the_browser_and_the_pdf_load_byte_identical_font_files(): void
    {
        foreach (array_keys(CertificateTypography::TYPEFACES) as $key) {
            $this->assertFileExists(CertificateTypography::pdfFontPath($key));
            $this->assertSame(hash_file('sha256', CertificateTypography::pdfFontPath($key)), hash_file('sha256', CertificateTypography::browserFontPath($key)), $key);
        }
        $this->assertFileExists(resource_path('fonts/certificate/LICENSE.txt'));
    }

    public function test_the_designer_css_declares_every_typeface_family_from_the_shared_source(): void
    {
        $css = file_get_contents(resource_path('css/document-designer.css'));
        foreach (CertificateTypography::TYPEFACES as $typeface) {
            $this->assertMatchesRegularExpression('/@font-face\s*\{[^}]*font-family:\s*"'.preg_quote($typeface['css_family'], '/').'"[^}]*fonts\/certificate\/'.preg_quote($typeface['file'], '/').'/', $css);
        }
    }

    public function test_the_final_pdf_embeds_the_configured_typeface_and_keeps_filipino_letters(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sbq');
        file_put_contents($path, CertificatePdf::twoPages());
        try {
            foreach (CertificateTypography::TYPEFACES as $key => $typeface) {
                config(['certificate.typeface' => $key]);
                $bytes = app(FinalCertificatePdf::class)->render($path, [['page_number' => 1, 'x_position' => 40, 'y_position' => 100,
                    'width' => 300, 'height' => 40, 'font_size' => 14, 'alignment' => 'center', 'text_behavior' => 'auto_resize', 'text' => 'Señora Ñiña Ibáñez']]);
                $this->assertStringContainsString(pathinfo($typeface['file'], PATHINFO_FILENAME), $bytes, $key);
                $this->assertStringContainsString('Señora Ñiña Ibáñez', (new Parser)->parseContent($bytes)->getPages()[0]->getText(), $key);
            }
        } finally {
            unlink($path);
        }
    }

    public function test_browser_values_are_the_renderer_constants(): void
    {
        config(['certificate.typeface' => 'sans']);
        $this->assertSame(['typeface' => 'sans', 'label' => 'DejaVu Sans Condensed', 'family' => 'SB Certificate Sans', 'unit' => 'pt',
            'line_height' => CertificateTypography::LINE_HEIGHT, 'min_size' => CertificateTypography::MIN_SIZE,
            'max_size' => CertificateTypography::MAX_SIZE, 'shrink_step' => CertificateTypography::SHRINK_STEP,
            'mm_per_point' => CertificateTypography::MM_PER_POINT], CertificateTypography::forBrowser());
        config(['certificate.typeface' => 'unknown']);
        $this->assertSame('serif', CertificateTypography::key(), 'an unknown setting falls back to the formal serif');
        $serif = CertificateTypography::renderer();
        config(['certificate.typeface' => 'sans']);
        $this->assertNotSame($serif, CertificateTypography::renderer(), 'a typeface change makes older previews stale');
    }
}
