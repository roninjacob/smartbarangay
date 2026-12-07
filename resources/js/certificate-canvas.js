import { baseline, clean, fitText, lineOffset } from './certificate-text-layout';

// Draws certificate text on a canvas the way FinalCertificatePdf writes it into the PDF: the same bundled
// typeface file, the same fit/shrink/wrap rule, the same alignment offsets and baselines, no kerning (tFPDF
// uses plain advance widths). The canvas is scaled so one unit is one PDF point. Used by the layout designer
// and the step 4 sample preview, so both show what the generated PDF will print.

export async function loadCertificateFont(typography) {
    if (!document.fonts?.load) return;
    try { await document.fonts.load(`16px "${typography.family}"`, 'Ññ'); } catch { /* the fallback font is still drawn */ }
}

export function textMeasurer(context, typography) {
    if ('fontKerning' in context) context.fontKerning = 'none';
    return (text, size) => {
        context.font = `${size}px "${typography.family}"`;
        return context.measureText(text).width;
    };
}

/**
 * Draws one page's placements. pointScale is CSS pixels per PDF point, ratio the device pixel ratio.
 * textFor(placement) returns the text to draw (sample value or field label), or '' to skip.
 * Returns the uids of placements whose text does not fit (the PDF would refuse them).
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
