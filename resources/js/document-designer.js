import { clampPlacement, pagePoint, overlappingPlacements } from './document-layout-geometry';
import { DocumentBuilderError, officialPdfBytes, saveDocumentLayout } from './document-builder-requests';
import { drawCertificateText, loadCertificateFont } from './certificate-canvas';
import { mmToPoints, pointsToMm } from './certificate-text-layout';
import { keepDraft, watchUnsaved } from './unsaved-guard';

// Layout designer (Service setup, step 3). Sa PDF points sine-save ang positions; millimetres ang nasa panel.
// Gamit ang sariling font at fit rule ng PDF sa pagguhit (certificate-canvas.js), kaya kung ano ang nasa page
// ay iyon ang mapi-print.
const MARGIN = 36; // guide lang: kalahating inch mula sa bawat gilid
const ZOOMS = [0.5, 0.75, 1, 1.25, 1.5, 2];
const root = document.querySelector('[data-document-designer]');
if (root) initialize(root);

async function initialize(root) {
    const find = (name) => root.querySelector(`[data-designer-${name}]`);
    const data = JSON.parse(find('data').textContent);
    const typography = data.typography;
    const fields = new Map(data.fields.map((field) => [field.key, field]));
    const positions = data.placements.map((position) => ({ ...position, uid: crypto.randomUUID() }));
    const stage = find('stage'), sheet = find('sheet'), canvas = find('canvas'), textCanvas = find('text'), overlay = find('overlay');
    const status = find('status'), save = find('save'), previous = find('previous'), next = find('next'), settings = find('settings');
    const guides = Object.fromEntries([...root.querySelectorAll('[data-guide]')].map((guide) => [guide.dataset.guide, guide]));
    let pdf, pageNumber = 1, pageSize, pointScale = 1, ratio = 1, zoom = 'fit';
    let selected = null, chosen = null, busy = false, rendering = false, pending = false, failed = false, overflowing = new Set();

    const message = (text, error = false) => { status.textContent = text; status.classList.toggle('is-error', error); };
    const selection = () => positions.find((position) => position.uid === selected);
    const onPage = () => positions.filter((position) => Number(position.page_number) === pageNumber);
    const sampleOn = () => find('sample').checked;
    const textFor = (position) => { const field = fields.get(position.key); return field ? (sampleOn() ? field.sample || field.label : field.label) : ''; };

    // Ano ang nasa page, wala ang ids na pang-visit na ito lang.
    const layout = () => positions.map(({ uid, ...position }) => position);
    const snapshot = () => JSON.stringify(layout());
    let savedLayout = snapshot();
    const dirty = () => snapshot() !== savedLayout;
    const part = { section: 'Document layout', dirty, keepsDraft: true };

    function changed() {
        draft.changed();
        const overlap = overlappingPlacements(positions).size > 0;
        message(overlap ? 'Fields overlap. Move or resize them before saving. Touching edges are allowed.'
            : overflowing.size ? 'Some sample text does not fit its box. Make the box larger or the text smaller.'
                : 'Unsaved layout changes. Click Save Layout when you are ready.', overlap || overflowing.size > 0);
    }

    function select(position) {
        selected = position?.uid ?? null;
        chosen = null;
        root.querySelectorAll('[data-designer-field]').forEach((button) => { button.classList.remove('is-chosen'); button.setAttribute('aria-pressed', 'false'); });
        settings.disabled = !position;
        find('selected').textContent = position ? fields.get(position.key).label : 'Select a placed field';
        find('hint').textContent = position ? 'Drag the box, use the arrow keys, or type exact sizes.' : 'Click a box on the page to change it.';
        fillPanel();
        draw();
    }

    function fillPanel() {
        const position = selection();
        root.querySelectorAll('[data-designer-input]').forEach((input) => {
            input.value = position ? pointsToMm(Number(position[input.dataset.designerInput]), typography) : '';
        });
        find('font').value = position ? position.font_size : 12;
        root.querySelectorAll('[data-designer-align]').forEach((button) => button.setAttribute('aria-checked', String(position?.alignment === button.dataset.designerAlign)));
        root.querySelectorAll('[data-designer-behavior]').forEach((button) => button.setAttribute('aria-checked', String(position?.text_behavior === button.dataset.designerBehavior)));
    }

    function draw() {
        if (!pageSize) return;
        overflowing = drawCertificateText(textCanvas, onPage(), { pointScale, ratio, typography, textFor, color: sampleOn() ? '#111111' : '#1E4E8C' });
        const focused = document.activeElement?.dataset?.placement;
        overlay.replaceChildren();
        const placed = find('placed');
        placed.replaceChildren();
        onPage().forEach((position) => {
            const field = fields.get(position.key);
            if (!field) return;
            const box = document.createElement('div');
            box.className = 'dz-box';
            box.classList.toggle('is-selected', position.uid === selected);
            box.classList.toggle('is-overflow', overflowing.has(position.uid));
            box.dataset.placement = position.uid;
            box.tabIndex = 0;
            box.setAttribute('role', 'button');
            box.setAttribute('aria-pressed', String(position.uid === selected));
            box.setAttribute('aria-label', `${field.label}${overflowing.has(position.uid) ? ', text does not fit' : ''}. Press Enter to select, arrow keys to move.`);
            Object.assign(box.style, {
                left: `${Number(position.x_position) / pageSize.width * 100}%`, top: `${Number(position.y_position) / pageSize.height * 100}%`,
                width: `${Number(position.width) / pageSize.width * 100}%`, height: `${Number(position.height) / pageSize.height * 100}%`,
            });
            const tag = document.createElement('span');
            tag.className = 'dz-box-tag';
            tag.textContent = field.label;
            const handle = document.createElement('span');
            handle.className = 'dz-resize';
            handle.dataset.resize = 'true';
            box.append(tag, handle);
            overlay.append(box);
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'dz-tool is-placed';
            item.classList.toggle('is-chosen', position.uid === selected);
            item.textContent = field.label;
            item.addEventListener('click', () => select(position));
            placed.append(item);
        });
        if (focused) overlay.querySelector(`[data-placement="${focused}"]`)?.focus({ preventScroll: true });
        if (!placed.childElementCount) {
            const note = document.createElement('p');
            note.className = 'dz-panel-note';
            note.textContent = 'Nothing placed on this page yet.';
            placed.append(note);
        }
    }

    // Dumidikit ang gilid o gitna ng box sa gitna ng page at sa margin guides, sa loob ng 6 screen pixels.
    function snap(position, resize) {
        Object.values(guides).forEach((guide) => guide.classList.remove('is-on'));
        if (!find('snap').checked) return position;
        const reach = 6 / pointScale;
        const result = { ...position };
        const axes = [
            ['x_position', 'width', pageSize.width, 'center-x'],
            ['y_position', 'height', pageSize.height, 'center-y'],
        ];
        for (const [start, size, total, centre] of axes) {
            const from = Number(result[start]), length = Number(result[size]);
            const targets = resize
                ? [[total - MARGIN, from + length, (value) => { result[size] = value - from; }, 'margin'], [total / 2, from + length, (value) => { result[size] = value - from; }, centre]]
                : [[total / 2, from + length / 2, (value) => { result[start] = value - length / 2; }, centre],
                    [MARGIN, from, (value) => { result[start] = value; }, 'margin'],
                    [total - MARGIN, from + length, (value) => { result[start] = value - length; }, 'margin']];
            const hit = targets.find(([target, current]) => Math.abs(target - current) <= reach);
            if (hit) { hit[2](hit[0]); guides[hit[3]].classList.add('is-on'); }
        }
        return result;
    }

    function add(key, x, y) {
        if (!pageSize || busy || rendering || failed || !fields.has(key) || positions.length >= 300) return;
        const width = Math.min(180, pageSize.width);
        const position = clampPlacement({ uid: crypto.randomUUID(), key, page_number: pageNumber, x_position: x - width / 2, y_position: y - 13,
            width, height: 26, font_size: 12, alignment: 'left', text_behavior: 'auto_resize' }, pageSize);
        positions.push(position);
        select(position);
        changed();
    }

    root.querySelectorAll('[data-designer-field]').forEach((button) => {
        button.setAttribute('aria-pressed', 'false');
        button.addEventListener('click', () => {
            if (busy || rendering || failed || !pageSize) return;
            select(null);
            chosen = button.dataset.designerField;
            button.classList.add('is-chosen');
            button.setAttribute('aria-pressed', 'true');
            message(`${button.textContent.trim()} chosen. Click the page where it goes, or focus the page and press Enter.`);
            if (matchMedia('(max-width: 1199.98px)').matches) sheet.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
        button.addEventListener('dragstart', (event) => { event.dataTransfer.setData('text/plain', button.dataset.designerField); event.dataTransfer.effectAllowed = 'copy'; });
    });
    overlay.addEventListener('dragover', (event) => { event.preventDefault(); event.dataTransfer.dropEffect = 'copy'; });
    overlay.addEventListener('drop', (event) => {
        event.preventDefault();
        if (!pageSize) return;
        const point = pagePoint(event.clientX, event.clientY, overlay.getBoundingClientRect(), pageSize);
        add(event.dataTransfer.getData('text/plain'), point.x, point.y);
    });

    let gesture = null;
    overlay.addEventListener('pointerdown', (event) => {
        if (busy || rendering || failed || !pageSize || event.button !== 0) return;
        const target = event.target.closest('[data-placement]');
        const point = pagePoint(event.clientX, event.clientY, overlay.getBoundingClientRect(), pageSize);
        if (!target) { if (chosen) add(chosen, point.x, point.y); else select(null); return; }
        const position = positions.find((item) => item.uid === target.dataset.placement);
        select(position);
        gesture = { pointer: event.pointerId, position, start: { ...position }, point, resize: !!event.target.closest('[data-resize]') };
        overlay.setPointerCapture(event.pointerId);
        event.preventDefault();
    });
    overlay.addEventListener('pointermove', (event) => {
        if (busy || !gesture || gesture.pointer !== event.pointerId) return;
        const point = pagePoint(event.clientX, event.clientY, overlay.getBoundingClientRect(), pageSize);
        const dx = point.x - gesture.point.x, dy = point.y - gesture.point.y;
        const update = { ...gesture.start };
        if (gesture.resize) {
            update.width = Math.max(12, Math.min(Number(update.width) + dx, pageSize.width - Number(update.x_position)));
            update.height = Math.max(12, Math.min(Number(update.height) + dy, pageSize.height - Number(update.y_position)));
        } else {
            update.x_position = Number(update.x_position) + dx;
            update.y_position = Number(update.y_position) + dy;
        }
        Object.assign(gesture.position, clampPlacement(snap(update, gesture.resize), pageSize));
        fillPanel();
        draw();
        changed();
    });
    const finish = (event) => {
        if (gesture?.pointer !== event.pointerId) return;
        gesture = null;
        Object.values(guides).forEach((guide) => guide.classList.remove('is-on'));
        if (overlay.hasPointerCapture(event.pointerId)) overlay.releasePointerCapture(event.pointerId);
    };
    overlay.addEventListener('pointerup', finish);
    overlay.addEventListener('pointercancel', finish);

    function update(values) {
        const position = selection();
        if (!position || busy || rendering) return;
        Object.assign(position, clampPlacement({ ...position, ...values }, pageSize));
        fillPanel();
        draw();
        changed();
    }

    overlay.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && chosen) { event.preventDefault(); add(chosen, pageSize.width / 2, pageSize.height / 3); return; }
        const position = selection();
        const step = mmToPoints(event.shiftKey ? 5 : 1, typography);
        const move = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[event.key];
        if (move && position) {
            event.preventDefault();
            update({ x_position: Number(position.x_position) + move[0], y_position: Number(position.y_position) + move[1] });
        } else if (event.key === 'Enter' && event.target.dataset.placement) {
            event.preventDefault();
            select(positions.find((item) => item.uid === event.target.dataset.placement));
        } else if ((event.key === 'Delete' || event.key === 'Backspace') && position && event.target.dataset.placement) {
            event.preventDefault();
            find('remove').click();
        }
    });

    root.querySelectorAll('[data-designer-input]').forEach((input) => input.addEventListener('change', () => {
        const value = Number(input.value);
        if (!Number.isFinite(value) || value < 0) { fillPanel(); return; }
        update({ [input.dataset.designerInput]: mmToPoints(value, typography) });
    }));
    const setFont = (value) => {
        const position = selection();
        if (!position) return;
        if (!Number.isFinite(value) || value < typography.min_size || value > typography.max_size) {
            message(`Choose a text size between ${typography.min_size} and ${typography.max_size}.`, true);
            fillPanel();
            return;
        }
        update({ font_size: Math.round(value * 2) / 2 });
    };
    find('font').addEventListener('change', () => setFont(Number(find('font').value)));
    root.querySelectorAll('[data-designer-font-step]').forEach((button) => button.addEventListener('click', () => {
        const position = selection();
        if (position) setFont(Math.min(typography.max_size, Math.max(typography.min_size, Number(position.font_size) + Number(button.dataset.designerFontStep))));
    }));
    root.querySelectorAll('[data-designer-align]').forEach((button) => button.addEventListener('click', () => update({ alignment: button.dataset.designerAlign })));
    root.querySelectorAll('[data-designer-behavior]').forEach((button) => button.addEventListener('click', () => update({ text_behavior: button.dataset.designerBehavior })));
    find('remove').addEventListener('click', () => {
        if (busy) return;
        const index = positions.findIndex((item) => item.uid === selected);
        if (index < 0) return;
        positions.splice(index, 1);
        select(null);
        overlay.focus();
        changed();
    });
    find('sample').addEventListener('change', draw);

    // Zoom: "Fit" ay puno ang stage; 100% ay ang printed size (1/72 inch ang isang point, 96 pixels bawat
    // inch sa CSS).
    root.querySelectorAll('[data-designer-zoom]').forEach((button) => button.addEventListener('click', () => {
        const current = zoom === 'fit' ? pointScale * 72 / 96 : zoom;
        const action = button.dataset.designerZoom;
        if (action === 'fit') zoom = 'fit';
        else if (action === 'actual') zoom = 1;
        else if (action === 'in') zoom = ZOOMS.find((level) => level > current + 0.01) ?? ZOOMS.at(-1);
        else zoom = [...ZOOMS].reverse().find((level) => level < current - 0.01) ?? ZOOMS[0];
        render();
    }));

    function fail(error) {
        failed = true;
        save.disabled = true;
        sheet.hidden = true;
        previous.disabled = next.disabled = true;
        message(error instanceof DocumentBuilderError ? error.message : 'The PDF could not be rendered. It may be unsupported, damaged, or require unavailable browser features. Ask the administrator to inspect the official PDF and viewer assets.', true);
    }

    async function render() {
        if (rendering) { pending = true; return; }
        rendering = true;
        save.disabled = true;
        previous.disabled = next.disabled = true;
        try {
            const page = await pdf.getPage(pageNumber), base = page.getViewport({ scale: 1 });
            pageSize = { width: base.width, height: base.height };
            let adjusted = false;
            const untouched = !dirty();
            onPage().forEach((position) => {
                const bounded = clampPlacement(position, pageSize);
                if (['x_position', 'y_position', 'width', 'height'].some((key) => Math.abs(Number(position[key]) - bounded[key]) > 0.001)) {
                    Object.assign(position, bounded);
                    adjusted = true;
                }
            });
            if (adjusted) {
                // Ang page ang gumawa ng palit na ito, hindi ang tao.
                if (untouched) savedLayout = snapshot();
                message('Some placements were adjusted to fit this page. Review them before saving.');
            }
            const fit = Math.max(1, stage.clientWidth - 32) / base.width;
            pointScale = zoom === 'fit' ? Math.min(fit, 96 / 72 * 1.25) : zoom * 96 / 72;
            ratio = Math.min(devicePixelRatio || 1, 2);
            const viewport = page.getViewport({ scale: pointScale * ratio });
            sheet.style.width = `${base.width * pointScale}px`;
            for (const each of [canvas, textCanvas]) { each.width = Math.ceil(viewport.width); each.height = Math.ceil(viewport.height); }
            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
            sheet.hidden = false;
            stage.classList.toggle('is-zoomed', zoom !== 'fit');
            find('zoom-label').textContent = zoom === 'fit' ? `Fit (${Math.round(pointScale * 72 / 96 * 100)}%)` : `${Math.round(zoom * 100)}%`;
            root.querySelectorAll('[data-designer-zoom="fit"], [data-designer-zoom="actual"]').forEach((button) => {
                button.setAttribute('aria-pressed', String(button.dataset.designerZoom === 'fit' ? zoom === 'fit' : zoom === 1));
            });
            const margin = guides.margin.style;
            Object.assign(margin, { left: `${MARGIN / base.width * 100}%`, right: `${MARGIN / base.width * 100}%`, top: `${MARGIN / base.height * 100}%`, bottom: `${MARGIN / base.height * 100}%` });
            find('page').textContent = `Page ${pageNumber} of ${pdf.numPages}`;
            canvas.setAttribute('aria-label', `Official document, page ${pageNumber} of ${pdf.numPages}`);
            draw();
        } catch (error) {
            fail(error);
        } finally {
            rendering = false;
            save.disabled = busy || failed;
            previous.disabled = failed || pageNumber <= 1;
            next.disabled = failed || pageNumber >= pdf.numPages;
            if (pending) { pending = false; render(); }
        }
    }
    previous.addEventListener('click', () => { if (rendering || busy || pageNumber <= 1) return; pageNumber--; select(null); render(); });
    next.addEventListener('click', () => { if (rendering || busy || pageNumber >= pdf.numPages) return; pageNumber++; select(null); render(); });

    save.addEventListener('click', async () => {
        if (busy || rendering || failed) return;
        if (overlappingPlacements(positions).size) { message('Fields overlap. Move or resize them before saving. Touching edges are allowed.', true); return; }
        busy = true;
        save.disabled = true;
        settings.disabled = true;
        message('Saving layout…');
        const sent = snapshot();
        const payload = { version: data.version, pdf_revision: data.pdf_revision, placements: positions.map((position) => {
            const field = fields.get(position.key);
            const result = { field_id: field.field_id, system_name: field.system_name };
            for (const key of ['page_number', 'x_position', 'y_position', 'width', 'height', 'font_size']) result[key] = Math.round(Number(position[key]) * 1000) / 1000;
            result.alignment = position.alignment;
            result.text_behavior = position.text_behavior;
            return result;
        }) };
        try {
            const result = await saveDocumentLayout(data.save_url, payload, document.querySelector('meta[name="csrf-token"]').content);
            data.version = result.version;
            savedLayout = sent;
            draft.clear();
            message('Document layout saved. The original PDF is unchanged.');
        } catch (error) {
            message(error.message || 'Unable to save. Your unsaved layout is still on this page.', true);
        } finally {
            busy = false;
            save.disabled = failed;
            settings.disabled = !selection();
        }
    });
    // Parehong tanong at draft gaya ng ibang mahabang admin forms. Hindi na kasya ang draft para sa ibang PDF
    // o field list.
    watchUnsaved(part);
    const draft = keepDraft({
        ...part, name: 'document-layout', element: root,
        read: () => ({ revision: data.pdf_revision, placements: layout() }),
        same: (earlier) => earlier.revision !== data.pdf_revision || JSON.stringify(earlier.placements) === snapshot(),
        restore: (earlier) => {
            const kept = earlier.placements.filter((position) => fields.has(position.key));
            positions.splice(0, positions.length, ...kept.map((position) => ({ ...position, uid: crypto.randomUUID() })));
            select(null);
            changed();
            if (pdf) render(); // kung hindi, ipapakita ito ng unang render
        },
    });

    try {
        let pdfjs, worker;
        try { [pdfjs, worker] = await Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')]); }
        catch { throw new DocumentBuilderError('The PDF viewer assets could not be loaded. Reload the page or ask the administrator to verify the deployed Vite build.'); }
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
        const [bytes] = await Promise.all([officialPdfBytes(data.pdf_url), loadCertificateFont(typography)]);
        try { pdf = await pdfjs.getDocument({ data: bytes, isEvalSupported: false, enableXfa: false, useSystemFonts: true }).promise; }
        catch (error) {
            if (error?.name === 'PasswordException') throw new DocumentBuilderError('The official PDF is password-protected. Upload an unencrypted supported PDF.');
            if (/worker/i.test(error?.message ?? '')) throw new DocumentBuilderError('The PDF worker could not start. Ask the administrator to verify the matching PDF.js worker asset, MIME type and browser compatibility.');
            throw error;
        }
        if (positions.some((position) => Number(position.page_number) > pdf.numPages)) message('Some saved fields refer to pages that are unavailable. Review the layout before saving.', true);
        else message('Choose a detail under “Add to the page”, then click where it goes.');
        await render();
        let lastWidth = 0;
        new ResizeObserver((entries) => {
            const width = Math.round(entries[0].contentRect.width);
            if (width !== lastWidth) { lastWidth = width; if (zoom === 'fit') render(); }
        }).observe(stage);
    } catch (error) {
        fail(error);
    }
}
