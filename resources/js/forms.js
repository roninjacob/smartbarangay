import { askConfirm } from './confirm-dialog';
import { busyLabel, errorSummaryTitle, formSnapshot, isDirty, isLockableForm, leavesPage, needsErrorSummary } from './form-helpers';

// Shared form behaviour for the signed-in pages (06H). The server still validates everything; this only
// prevents double submits, points people at validation errors and warns before unsaved work is lost.

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

// 1. No double submit -------------------------------------------------------------------------------------
// A POST form that returns a download never leaves the page, so its buttons come back after a while.
const DOWNLOAD_SAFETY_MS = 20000;
const locked = new Map();

function submitButtons(form) {
    return [...form.elements].filter((element) => element.matches?.('button[type="submit"], button:not([type]), input[type="submit"]'));
}

function lock(form, submitter) {
    const buttons = submitButtons(form);
    const clicked = submitter && buttons.includes(submitter) ? submitter : buttons[0];
    // A disabled button is not sent with the form, so a named button ("Save and continue") keeps its value here.
    form.querySelector('[data-submitter-copy]')?.remove();
    if (clicked?.name) {
        const copy = Object.assign(document.createElement('input'), { type: 'hidden', name: clicked.name, value: clicked.value });
        copy.dataset.submitterCopy = '';
        form.append(copy);
    }
    const saved = buttons.map((button) => [button, button.disabled, button.innerHTML]);
    buttons.forEach((button) => { button.disabled = true; });
    if (clicked && clicked.tagName === 'BUTTON') {
        const label = busyLabel(clicked.dataset.savingLabel, form.querySelector('input[name="_method"]')?.value);
        const spinner = Object.assign(document.createElement('span'), { className: 'spinner-border spinner-border-sm', role: 'presentation' });
        spinner.setAttribute('aria-hidden', 'true');
        clicked.replaceChildren(spinner, document.createTextNode(` ${label}`));
    }
    form.setAttribute('aria-busy', 'true');
    form.dataset.busy = '1';
    const timer = window.setTimeout(() => unlock(form), DOWNLOAD_SAFETY_MS);
    locked.set(form, { saved, timer });
}

function unlock(form) {
    const state = locked.get(form);
    if (!state) return;
    window.clearTimeout(state.timer);
    state.saved.forEach(([button, disabled, html]) => { button.disabled = disabled; button.innerHTML = html; });
    form.querySelector('[data-submitter-copy]')?.remove();
    form.removeAttribute('aria-busy');
    delete form.dataset.busy;
    locked.delete(form);
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
    const lockable = isLockableForm({
        method: form.getAttribute('method') ?? 'get', target: form.getAttribute('target') ?? '',
        optOut: form.hasAttribute('data-no-submit-lock'),
        // The sign-in pages keep their own wording (auth.js); the ready-for-pickup modal manages itself.
        handledElsewhere: form.hasAttribute('data-auth-form') || form.hasAttribute('data-ready-modal'),
    });
    if (!lockable) return;
    if (form.dataset.busy === '1') {
        event.preventDefault(); // a second Enter or click while the first one is on its way
        return;
    }
    lock(form, event.submitter);
});

// Back/forward cache and validation errors that return to this page: every button works again.
window.addEventListener('pageshow', () => [...locked.keys()].forEach(unlock));

// 2. Clear validation ---------------------------------------------------------------------------------------
function labelFor(field) {
    const label = field.id ? document.querySelector(`label[for="${CSS.escape(field.id)}"]`) : null;
    return (label?.textContent ?? field.getAttribute('aria-label') ?? field.name ?? 'This field').replace(/\s*\*\s*$/, '').trim();
}

function linkMessage(field, index) {
    const holder = field.closest('.ui-field, .pf-field, .form-field, .mb-3, .sv-field, td, fieldset') ?? field.parentElement;
    const message = holder?.querySelector('.invalid-feedback');
    if (!message) return null;
    if (!message.id) message.id = `${field.id || 'field'}-error-${index}`;
    const describedBy = new Set((field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean));
    describedBy.add(message.id);
    field.setAttribute('aria-describedby', [...describedBy].join(' '));
    return message.textContent.trim();
}

function showValidation() {
    const forms = [...document.querySelectorAll('form')].filter((form) => form.querySelector('.is-invalid'));
    forms.forEach((form, formIndex) => {
        const fields = [...form.querySelectorAll('input.is-invalid, select.is-invalid, textarea.is-invalid')];
        const visible = fields.filter((field) => field.type !== 'hidden' && field.getClientRects().length > 0);
        visible.forEach((field, index) => {
            field.setAttribute('aria-invalid', 'true');
            field.dataset.errorMessage = linkMessage(field, index) ?? '';
        });
        if (formIndex > 0 || !visible.length) return;
        const fieldCount = form.querySelectorAll('input:not([type="hidden"]), select, textarea').length;
        if (needsErrorSummary(visible.length, fieldCount, form.hasAttribute('data-error-summary'))) {
            const summary = document.createElement('div');
            summary.className = 'form-error-summary';
            summary.setAttribute('role', 'alert');
            summary.tabIndex = -1;
            const title = Object.assign(document.createElement('p'), { className: 'form-error-summary-title', textContent: errorSummaryTitle(visible.length) });
            const list = document.createElement('ul');
            visible.forEach((field) => {
                const item = document.createElement('li');
                const link = Object.assign(document.createElement('a'), { href: `#${field.id}`, textContent: `${labelFor(field)}: ${field.dataset.errorMessage || 'check this field.'}` });
                link.addEventListener('click', (event) => { event.preventDefault(); field.focus(); });
                item.append(link);
                list.append(item);
            });
            summary.append(title, list);
            form.prepend(summary);
            summary.scrollIntoView({ block: 'start', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
            summary.focus({ preventScroll: true });
        } else {
            visible[0].scrollIntoView({ block: 'center', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
            visible[0].focus({ preventScroll: true });
        }
    });
}
showValidation();

// 3. Unsaved changes on long admin forms ---------------------------------------------------------------------
const unsavedSources = new Set();
let leaving = false;

/** A page part with its own state (the document designer) can join the same warning. Returns an unregister function. */
export function registerUnsavedSource(isUnsaved) {
    unsavedSources.add(isUnsaved);
    return () => unsavedSources.delete(isUnsaved);
}

const hasUnsavedWork = () => !leaving && [...unsavedSources].some((isUnsaved) => isUnsaved());

document.querySelectorAll('form[data-unsaved-warning]').forEach((form) => {
    const snapshot = () => formSnapshot(new FormData(form).entries());
    // A form shown again after a validation error holds typed values that are not saved yet.
    const startsUnsaved = form.querySelector('.is-invalid') !== null;
    let initial = snapshot();
    let submitting = false;
    form.addEventListener('submit', (event) => { if (!event.defaultPrevented) submitting = true; });
    window.addEventListener('pageshow', (event) => {
        submitting = false;
        if (event.persisted) initial = snapshot();
    });
    registerUnsavedSource(() => !submitting && (startsUnsaved || isDirty(initial, snapshot())));
});

window.addEventListener('beforeunload', (event) => {
    if (!hasUnsavedWork()) return;
    event.preventDefault();
    event.returnValue = '';
});

document.addEventListener('click', async (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || event.defaultPrevented || event.button !== 0) return;
    const leaves = leavesPage({
        href: link.getAttribute('href'), currentHref: window.location.href, target: link.getAttribute('target') ?? '',
        download: link.hasAttribute('download'), modified: event.metaKey || event.ctrlKey || event.shiftKey || event.altKey,
    });
    if (!leaves || !hasUnsavedWork()) return;
    event.preventDefault();
    const leave = await askConfirm({
        title: 'Leave without saving?', detail: 'Your changes on this page are not saved yet. If you leave now, they will be lost.',
        action: 'Leave page',
    });
    if (leave) {
        leaving = true;
        window.location.assign(link.href);
    } else {
        link.focus();
    }
});
