<?php

namespace App\Support;

use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tfpdf\Fpdi;

/**
 * Puts a see-through diagonal "PREVIEW ONLY — NOT VALID" mark over every page of a finished PDF. Used only on the
 * copy a resident opens. The final certificate is rendered by FinalCertificatePdf alone and never passes through here.
 */
class PreviewOnlyPdf extends Fpdi
{
    public const MARK = 'PREVIEW ONLY — NOT VALID';

    private const ANGLE = 35;

    private const OPACITY = '0.28';

    private ?int $opacityObject = null;

    public static function mark(string $bytes): string
    {
        $pdf = new self('P', 'pt');
        try {
            return $pdf->stamped($bytes);
        } finally {
            $pdf->cleanUp(true);
        }
    }

    private function stamped(string $bytes): string
    {
        $this->SetAutoPageBreak(false);
        $this->SetMargins(0, 0, 0);
        $typeface = CertificateTypography::typeface();
        $this->AddFont($typeface['pdf_family'], '', $typeface['file'], true);
        $count = $this->setSourceFile(StreamReader::createByString($bytes));
        for ($page = 1; $page <= $count; $page++) {
            $template = $this->importPage($page);
            $size = $this->getTemplateSize($template);
            $this->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $this->useTemplate($template);
            $this->stampPage($typeface['pdf_family'], (float) $size['width'], (float) $size['height']);
        }

        return $this->Output('S');
    }

    /** Three rows, so no part of the certificate can be cropped out without the mark. */
    private function stampPage(string $family, float $width, float $height): void
    {
        $this->SetFont($family, '', 10);
        $diagonal = min($width / cos(deg2rad(self::ANGLE)), $height / sin(deg2rad(self::ANGLE)));
        $this->SetFont($family, '', max(8.0, 10 * 0.82 * $diagonal / $this->GetStringWidth(self::MARK)));
        $half = $this->GetStringWidth(self::MARK) / 2;
        $this->SetTextColor(176, 32, 32);
        foreach ([0.22, 0.5, 0.78] as $row) {
            $x = $width / 2;
            $y = $height * (1 - $row);
            $cos = cos(deg2rad(self::ANGLE));
            $sin = sin(deg2rad(self::ANGLE));
            $this->_out(sprintf('q /PreviewMark gs %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 0 %.2F cm', $cos, $sin, -$sin, $cos, $x, $y, -$height));
            $this->Text(-$half, 0, self::MARK);
            $this->_out('Q');
        }
    }

    protected function _putresources()
    {
        $this->_newobj();
        $this->opacityObject = $this->n;
        $this->_put('<</Type /ExtGState /ca '.self::OPACITY.' /CA '.self::OPACITY.'>>');
        $this->_put('endobj');
        parent::_putresources();
    }

    protected function _putresourcedict()
    {
        parent::_putresourcedict();
        $this->_put('/ExtGState <</PreviewMark '.$this->opacityObject.' 0 R>>');
    }
}
