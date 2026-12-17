// New request wizard helpers (06D). Progressive enhancement only: without JavaScript the service list is
// complete and the native file inputs (which cover each upload tile) still accept a tap or a dropped file.
import { formatFileSize, matchesServiceSearch } from './resident-request-helpers';

// QR ticket page: the Print button opens the browser print dialog; the print styles are in resident.css.
document.querySelector('[data-ticket-print]')?.addEventListener('click', () => window.print());

// The boat sails from the step the resident was on; choosing another day on the calendar stays on the same step.
document.querySelectorAll('[data-wizard]').forEach((wizard) => {
    const nav = wizard.querySelector('[data-wizard-step]');
    const step = Number(nav.dataset.wizardStep);
    let last = 0;
    try {
        last = Number(sessionStorage.getItem('sb-wizard-step')) || 0;
        sessionStorage.setItem('sb-wizard-step', String(step));
    } catch { /* storage is blocked: no memory of the last step */ }
    if (last === step) return;
    nav.style.setProperty('--from', String(last || Math.max(1, step - 1)));
    wizard.style.setProperty('--way', last > step ? '-1' : '1');
    wizard.classList.add('is-sailing');
});

// Steps 1 and 3: say what is chosen above the Continue button and on the ticket stub.
document.querySelectorAll('[data-wizard-pick]').forEach((form) => {
    const line = form.querySelector('[data-pick-line]');
    const rows = document.querySelectorAll('[data-pick-row]');
    const show = (animate) => {
        const card = form.querySelector('[data-pick] input:checked')?.closest('[data-pick]');
        if (!card || !line) return;
        line.querySelector('[data-pick-text]').textContent = `${card.dataset.pick} · ${card.dataset.pickNote}`;
        line.hidden = false;
        rows.forEach((row) => {
            row.classList.add('is-done');
            row.classList.toggle('is-new', animate);
            const name = row.querySelector('[data-pick-name]');
            if (name) name.textContent = card.dataset.pick;
            const fee = row.querySelector('[data-pick-fee]');
            if (fee) fee.textContent = card.dataset.pickNote;
        });
    };
    form.addEventListener('change', () => show(true));
    window.addEventListener('pageshow', () => show(false));
    show(false);
});

// The row of open days starts at the chosen one.
const chosenDay = document.querySelector('.rc-agenda .is-selected');
if (chosenDay) chosenDay.closest('.rc-agenda').scrollLeft = chosenDay.parentElement.offsetLeft - 24;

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
