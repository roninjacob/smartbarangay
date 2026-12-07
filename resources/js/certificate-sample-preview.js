import { drawCertificateText, loadCertificateFont } from './certificate-canvas';
import { officialPdfBytes } from './document-builder-requests';

// Service setup, step 4: the official PDF with the saved layout filled in with made-up sample data, drawn the
// same way as the designer and the generated PDF (certificate-canvas.js). Read only; nothing is saved.
const root = document.querySelector('[data-certificate-sample]');
if (root) initialize(root);

async function initialize(root) {
    const find = (name) => root.querySelector(`[data-sample-${name}]`);
    const data = JSON.parse(find('data').textContent);
    const fields = new Map(data.fields.map((field) => [field.key, field]));
    const sheet = find('sheet'), canvas = find('canvas'), text = find('text'), status = find('status');
    let pdf, pageNumber = 1, busy = false;

    async function render() {
        if (busy) return;
        busy = true;
        try {
            const page = await pdf.getPage(pageNumber), base = page.getViewport({ scale: 1 });
            const pointScale = Math.min(Math.max(1, root.querySelector('.sv-sample-stage').clientWidth - 24), 820) / base.width;
            const ratio = Math.min(devicePixelRatio || 1, 2);
            const viewport = page.getViewport({ scale: pointScale * ratio });
            sheet.style.width = `${base.width * pointScale}px`;
            for (const each of [canvas, text]) { each.width = Math.ceil(viewport.width); each.height = Math.ceil(viewport.height); }
            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
            const placements = data.placements.filter((placement) => Number(placement.page_number) === pageNumber);
            const overflowing = drawCertificateText(text, placements, { pointScale, ratio, typography: data.typography,
                textFor: (placement) => fields.get(placement.key)?.sample ?? '' });
            sheet.hidden = false;
            status.textContent = overflowing.size ? 'Some sample text does not fit its box. Adjust the layout in step 3.' : '';
            status.hidden = !overflowing.size;
            find('page').textContent = `Page ${pageNumber} of ${pdf.numPages}`;
            find('controls').hidden = pdf.numPages < 2;
            find('previous').disabled = pageNumber <= 1;
            find('next').disabled = pageNumber >= pdf.numPages;
        } finally {
            busy = false;
        }
    }
    const fail = () => { sheet.hidden = true; status.hidden = false; status.textContent = 'The sample preview could not be displayed. The blank template preview below still works.'; };
    find('previous').addEventListener('click', () => { if (pageNumber > 1) { pageNumber--; render().catch(fail); } });
    find('next').addEventListener('click', () => { if (pageNumber < pdf.numPages) { pageNumber++; render().catch(fail); } });
    try {
        const [[pdfjs, worker], bytes] = await Promise.all([
            Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')]),
            officialPdfBytes(data.pdf_url), loadCertificateFont(data.typography),
        ]);
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
        pdf = await pdfjs.getDocument({ data: bytes, isEvalSupported: false, enableXfa: false, useSystemFonts: true }).promise;
        await render();
        let lastWidth = 0;
        new ResizeObserver((entries) => {
            const width = Math.round(entries[0].contentRect.width);
            if (width !== lastWidth) { lastWidth = width; render().catch(fail); }
        }).observe(root);
    } catch {
        fail();
    }
}
