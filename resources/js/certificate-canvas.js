import { baseline, clean, fitText, lineOffset } from './certificate-text-layout';

// Gumuguhit ng text ng certificate sa canvas gaya ng pagsulat ng FinalCertificatePdf sa PDF: parehong font
// file, parehong fit/shrink/wrap rule, parehong alignment at baseline, walang kerning (plain advance widths
// ang tFPDF). Naka-scale ang canvas na isang unit ay isang PDF point. Gamit ng layout designer at step 4
// sample preview, kaya pareho sila ng lalabas sa PDF.

export async function loadCertificateFont(typography) {
    if (!document.fonts?.load) return;
    try { await document.fonts.load(`16px "${typography.family}"`, 'Ññ'); } catch { /* iguguhit pa rin gamit ang fallback font */ }
}

export function textMeasurer(context, typography) {
    if ('fontKerning' in context) context.fontKerning = 'none';
    return (text, size) => {
        context.font = `${size}px "${typography.family}"`;
        return context.measureText(text).width;
    };
}

/**
 * Gumuguhit ng placements ng isang page. Ang pointScale ay CSS pixels bawat PDF point, ang ratio ay device
 * pixel ratio. Ibinabalik ng textFor(placement) ang text (sample o label ng field), o '' para laktawan.
 * Ibinabalik ang uids ng placements na hindi kasya ang text (tatanggihan din ng PDF).
 */
export function drawCertificateText(canvas, placements, { pointScale, ratio, typography, textFor, color = '#111111' }) {
    const context = canvas.getContext('2d');
    context.setTransform(1, 0, 0, 1, 0, 0);
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.setTransform(pointScale * ratio, 0, 0, pointScale * ratio, 0, 0);
    context.textBaseline = 'alphabetic';
    context.fillStyle = color;
    const measure = textMeasurer(context, typography);
    const overflowing = new Set();
    for (const placement of placements) {
        const text = clean(textFor(placement) ?? '');
        if (text === '') continue;
        const box = { x: Number(placement.x_position), y: Number(placement.y_position), width: Number(placement.width), height: Number(placement.height) };
        const fit = fitText({ text, width: box.width, height: box.height, size: Number(placement.font_size), behavior: placement.text_behavior }, measure, typography);
        if (!fit.fits) overflowing.add(placement.uid);
        const size = Math.max(fit.size, typography.min_size);
        context.save();
        context.beginPath();
        context.rect(box.x, box.y, box.width, box.height);
        context.clip();
        context.font = `${size}px "${typography.family}"`;
        fit.lines.forEach((line, index) => {
            context.fillText(line, box.x + lineOffset(measure(line, size), box.width, placement.alignment), baseline(box.y, size, index, typography));
        });
        context.restore();
    }
    return overflowing;
}
