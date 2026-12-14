// New request wizard helpers (06D). Progressive enhancement only: without JavaScript the service list is
// complete and the native file inputs (which cover each upload tile) still accept a tap or a dropped file.
import { formatFileSize, matchesServiceSearch } from './resident-request-helpers';

// QR ticket page: the Print button opens the browser print dialog; the print styles are in resident.css.
document.querySelector('[data-ticket-print]')?.addEventListener('click', () => window.print());

// Step 1: filter the service cards as the resident types.
document.querySelectorAll('[data-service-filter]').forEach((input) => {
    const list = document.getElementById(input.dataset.serviceFilter);
    if (!list) return;
    const cards = [...list.querySelectorAll('[data-service-card]')];
    const empty = input.form?.querySelector('[data-service-no-match]');
    const status = input.parentElement.querySelector('[data-service-filter-status]');
    input.addEventListener('input', () => {
        const query = input.value.trim().toLowerCase();
        let shown = 0;
        cards.forEach((card) => {
            const match = matchesServiceSearch(card.dataset.serviceCard, query);
            card.hidden = !match;
            if (match) shown += 1;
        });
        if (empty) empty.hidden = shown > 0;
        if (status) status.textContent = query === '' ? '' : `${shown} ${shown === 1 ? 'service' : 'services'} shown`;
    });
});

// Step 4: upload tiles show the chosen file with Replace and Remove; dragging highlights the tile.
document.querySelectorAll('[data-upload-tile]').forEach((tile) => {
    const input = tile.querySelector('[data-upload-input]');
    const drop = tile.querySelector('[data-upload-drop]');
    const emptyView = tile.querySelector('[data-upload-empty]');
    const fileView = tile.querySelector('[data-upload-file]');
    const actions = tile.querySelector('[data-upload-actions]');
    if (!input || !drop) return;

    const render = () => {
        const file = input.files?.[0];
        drop.classList.toggle('has-file', Boolean(file));
        emptyView.hidden = Boolean(file);
        fileView.hidden = !file;
        actions.hidden = !file;
        if (file) {
            fileView.querySelector('[data-upload-name]').textContent = file.name;
            fileView.querySelector('[data-upload-size]').textContent = `${formatFileSize(file.size)} · ready to upload`;
        }
    };
    input.addEventListener('change', render);
    ['dragenter', 'dragover'].forEach((type) => drop.addEventListener(type, () => drop.classList.add('is-dragging')));
    ['dragleave', 'drop'].forEach((type) => drop.addEventListener(type, () => drop.classList.remove('is-dragging')));
    tile.querySelector('[data-upload-remove]')?.addEventListener('click', () => {
        input.value = '';
        render();
        input.focus();
    });
    window.addEventListener('pageshow', render);
    render();
});
