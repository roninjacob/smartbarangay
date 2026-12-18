// Paano kumakasya ang text ng isang field sa box nito. Kapareho ito step by step ng
// App\Support\CertificateTextLayout (sa PDF); chine-check ang tests/Fixtures/certificate-text-layout.json sa
// dalawa kaya hindi sila magkakaiba. Ang measure(text, size) ay nagbibigay ng width sa PDF points; galing sa
// CertificateTypography::forBrowser() ang typography.

const SPACE = /[\t\n\v\f\r ]+/gu;
// Gaya ng PHP trim(): space, tab, newline, carriage return, NUL at vertical tab (hindi form feed).
const phpTrim = (text) => text.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/gu, '');

export function clean(text) {
    return String(text).replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/gu, '');
}

function lines(text, width, font, measure) {
    const result = [];
    for (const paragraph of text.replace(/\r\n|\r/g, '\n').split('\n')) {
        let line = '';
        for (const word of phpTrim(paragraph).split(SPACE)) {
            const candidate = line === '' ? word : `${line} ${word}`;
            if (measure(candidate, font) <= width) { line = candidate; continue; }
            if (line !== '') { result.push(line); line = ''; }
            for (const letter of Array.from(word)) {
                if (line !== '' && measure(line + letter, font) > width) { result.push(line); line = ''; }
                line += letter;
            }
        }
        result.push(line);
    }
    return result;
}

export function fitText({ text, width, height, size, behavior }, measure, typography) {
    let font = Math.min(typography.max_size, Math.max(typography.min_size, Number(size)));
    const wrap = behavior === 'wrap';
    let result;
    do {
        result = wrap ? lines(text, width, font, measure) : [text.replace(SPACE, ' ')];
        const fits = result.length * font * typography.line_height <= height
            && Math.max(...result.map((line) => measure(line, font))) <= width;
        if (fits) return { size: font, lines: result, fits: true };
        font -= typography.shrink_step;
    } while (font >= typography.min_size);
    return { size: font, lines: result, fits: false };
}

export function lineOffset(lineWidth, boxWidth, alignment) {
    if (alignment === 'center') return (boxWidth - lineWidth) / 2;
    if (alignment === 'right') return boxWidth - lineWidth;
    return 0;
}

export function baseline(top, size, index, typography) {
    return top + size + index * size * typography.line_height;
}

export function pointsToMm(points, typography) {
    return Math.round(points * typography.mm_per_point * 10) / 10;
}

export function mmToPoints(mm, typography) {
    return Math.round(mm / typography.mm_per_point * 1000) / 1000;
}
