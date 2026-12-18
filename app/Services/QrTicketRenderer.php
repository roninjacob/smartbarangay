<?php

namespace App\Services;

use App\Models\QrTicket;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Ginagawang SVG image ang QR ticket. */
class QrTicketRenderer
{
    /** SVG ng QR code ng ticket (itim sa puti, may quiet zone). */
    public function render(QrTicket $ticket): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd));
        $svg = $writer->writeString($ticket->encodedPayload());

        // 8.65 px ang modules sa 320 px, kaya nasa pagitan ng pixels ang gilid. Dahil sa crispEdges, purong itim sa
        // puti ito imbes na grey, mas madaling basahin ng scanner.
        return preg_replace('/<svg /', '<svg shape-rendering="crispEdges" ', $svg, 1);
    }
}
