<?php

namespace App\Support;

use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\Tfpdf\Fpdi;

/** Pinagsasama sa isang PDF ang mga tapos na certificate. Bawat page ay may sariling laki at laman pa rin. */
final class CombinedPdf
{
    /** @param  list<string>  $documents  PDF bytes */
    public static function merge(array $documents): string
    {
        if (count($documents) === 1) {
            return $documents[0];
        }
        $pdf = new Fpdi('P', 'pt');
        try {
            $pdf->SetAutoPageBreak(false);
            $pdf->SetMargins(0, 0, 0);
            foreach ($documents as $bytes) {
                $count = $pdf->setSourceFile(StreamReader::createByString($bytes));
                for ($page = 1; $page <= $count; $page++) {
                    $template = $pdf->importPage($page);
                    $size = $pdf->getTemplateSize($template);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($template);
                }
            }

            return $pdf->Output('S');
        } finally {
            $pdf->cleanUp(true);
        }
    }
}
