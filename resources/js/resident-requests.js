// Helpers ng New request wizard. Dagdag lang: kapag walang JavaScript, kumpleto pa rin ang service list at
// tumatanggap pa rin ng tap o dropped file ang native file inputs.
import { formatFileSize, matchesServiceSearch } from './resident-request-helpers';

// QR ticket page: binubuksan ng Print button ang print dialog; nasa resident.css ang print styles.
document.querySelector('[data-ticket-print]')?.addEventListener('click', () => window.print());

// Naglalayag ang bangka mula sa step na pinanggalingan ng resident; nananatili sa parehong step kapag ibang
// araw ang pinili sa calendar.
document.querySelectorAll('[data-wizard]').forEach((wizard) => {
    const nav = wizard.querySelector('[data-wizard-step]');
    const step = Number(nav.dataset.wizardStep);
    let last = 0;
    try {
        last = Number(sessionStorage.getItem('sb-wizard-step')) || 0;
        sessionStorage.setItem('sb-wizard-step', String(step));
    } catch { /* blocked ang storage: hindi matatandaan ang huling step */ }
    if (last === step) return;
    nav.style.setProperty('--from', String(last || Math.max(1, step - 1)));
    wizard.style.setProperty('--way', last > step ? '-1' : '1');
    wizard.classList.add('is-sailing');
});

// Steps 1 at 3: sinasabi ang napili sa taas ng Continue button at sa ticket stub.
document.querySelectorAll('[data-wizard-pick]').forEach((form) => {
    // Native validation fires once per radio. Announce the group error only once.
    const error = form.querySelector('.rr-pick-error');
    const choices = [...form.querySelectorAll('.rv-option-input[required]:enabled')];
    const filter = form.querySelector('[data-service-filter]');
    const clearError = () => {
        error.hidden = true;
        choices.forEach((choice) => {
            choice.removeAttribute('aria-invalid');
            choice.removeAttribute('aria-errormessage');
        });
    };
    if (error) {
        if (!choices.length && form.querySelector('[data-service-card]')) {
            error.querySelector('span').textContent = 'No service is available to select. Check the details on each card.';
            error.hidden = false;
            form.querySelector('button[type="submit"]').disabled = true;
            return;
        }
        form.addEventListener('invalid', (event) => {
            if (!choices.includes(event.target) || !event.target.validity.valueMissing) return;
            event.preventDefault();
            if (event.target !== choices[0]) return;
            const first = choices.find(choice => !choice.closest('[hidden]'));
            if (filter) error.querySelector('span').textContent = first
                ? 'Choose a service to continue.'
                : 'Change your search to find an available service.';
            error.hidden = false;
            choices.forEach((choice) => {
                choice.setAttribute('aria-invalid', 'true');
                choice.setAttribute('aria-errormessage', error.id);
            });
            (first || filter)?.focus({ preventScroll: true });
            (first ? error : filter || error).scrollIntoView({ block: 'center' });
        }, true);
        form.addEventListener('change', clearError);
        filter?.addEventListener('input', clearError);
    }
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

// Nagsisimula sa napiling araw ang row ng bukas na araw.
const chosenDay = document.querySelector('.rc-agenda .is-selected');
if (chosenDay) chosenDay.closest('.rc-agenda').scrollLeft = chosenDay.parentElement.offsetLeft - 24;

// Step 1: sina-salain ang service cards habang nagta-type ang resident.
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

// Step 4: ipinapakita ng upload tiles ang napiling file na may Replace at Remove; naka-highlight ang tile
// kapag nagda-drag.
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
