<?php

namespace App\Services;

use App\Support\CertificateTextLayout;
use App\Support\CertificateTypography;
use Illuminate\Validation\ValidationException;
use setasign\Fpdi\Tfpdf\Fpdi;

/** Dito ginagawa ang final na PDF ng certificate: sinusulat ang bawat field sa official PDF gamit ang layout. */
class FinalCertificatePdf
{
    /** Ibinabalik ang PDF bytes na may nakasulat na values. */
    public function render(string $path, array $placements): string
    {
        app(DocumentLayout::class)->validate($path, $placements, 'document');
        $pdf = new Fpdi('P', 'pt');
        try {
            return $this->fill($pdf, $path, $placements);
        } finally {
            $pdf->cleanUp(true);
        }
    }

    private function fill(Fpdi $pdf, string $path, array $placements): string
    {
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        // Galing sa CertificateTypography ang typeface, line height at shrink rule, gaya ng sa designer.
        $typeface = CertificateTypography::typeface();
        $pdf->AddFont($typeface['pdf_family'], '', $typeface['file'], true);
        $measure = function (string $text, float $size) use ($pdf, $typeface): float {
            $pdf->SetFont($typeface['pdf_family'], '', $size);

            return $pdf->GetStringWidth($text);
        };
        $count = $pdf->setSourceFile($path);
        foreach ($placements as $position) {
            if (($position['page_number'] ?? 0) < 1 || $position['page_number'] > $count) {
                $this->fail();
            }
        }
        for ($page = 1; $page <= $count; $page++) {
            $template = $pdf->importPage($page);
            $size = $pdf->getTemplateSize($template);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template);
            foreach ($placements as $position) {
                if ((int) $position['page_number'] !== $page) {
                    continue;
                }
                $x = (float) $position['x_position'];
                $y = (float) $position['y_position'];
                $width = (float) $position['width'];
                $fit = CertificateTextLayout::fit(CertificateTextLayout::clean($position['text']), $width,
                    (float) $position['height'], (float) $position['font_size'], $position['text_behavior'], $measure);
                if (! $fit['fits']) {
                    throw ValidationException::withMessages(['document' => 'Saved document text does not fit its field box. Review the document layout before generating a certificate.']);
                }
                $pdf->SetFont($typeface['pdf_family'], '', $fit['size']);
                foreach ($fit['lines'] as $index => $line) {
                    $offset = CertificateTextLayout::offset($pdf->GetStringWidth($line), $width, $position['alignment']);
                    // Baseline ang gamit ng Text(). Nasa loob ng naka-save na box ang buong taas ng linya.
                    $pdf->Text($x + $offset, CertificateTextLayout::baseline($y, $fit['size'], $index), $line);
                }
            }
        }

        return $pdf->Output('S');
    }

    private function fail(): never
    {
        throw ValidationException::withMessages(['document' => 'The saved document layout has overlapping fields or positions outside the PDF pages. Review the layout before generating a certificate.']);
    }
}
