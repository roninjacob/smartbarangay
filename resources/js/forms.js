import './unsaved-guard'; // una: nauuna ang tanong nito bago ma-lock ang form
import { setupResidentInputs } from './resident-inputs';
import { busyLabel, errorSummaryTitle, isLockableForm, needsErrorSummary } from './form-helpers';

// Shared na form behaviour para sa naka-sign in na pages. Server pa rin ang nagva-validate; iniiwasan lang
// dito ang double submit at itinuturo ang validation errors.

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

// 1. Iwas double submit. Hindi umaalis sa page ang POST form na nagda-download, kaya bumabalik ang buttons
// pagkalipas ng ilang segundo.
const DOWNLOAD_SAFETY_MS = 20000;
const locked = new Map();

function submitButtons(form) {
    return [...form.elements].filter((element) => element.matches?.('button[type="submit"], button:not([type]), input[type="submit"]'));
}

function lock(form, submitter) {
    const buttons = submitButtons(form);
    const clicked = submitter && buttons.includes(submitter) ? submitter : buttons[0];
    // Hindi sinesend ang disabled na button, kaya dito pinapanatili ang value ng named button ("Save and
    // continue").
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
        // May sariling wording ang sign-in pages (auth.js); ang ready-for-pickup modal ay may sariling
        // handling.
        handledElsewhere: form.hasAttribute('data-auth-form') || form.hasAttribute('data-ready-modal'),
    });
    if (!lockable) return;
    if (form.dataset.busy === '1') {
        event.preventDefault(); // pangalawang Enter o click habang papunta pa ang una
        return;
    }
    lock(form, event.submitter);
});

// Back/forward cache at validation errors na bumabalik sa page: gumagana ulit lahat ng buttons.
window.addEventListener('pageshow', () => [...locked.keys()].forEach(unlock));

// 2. Pag-clear ng validation errors.
const inputForms = 'form[data-registration], form[data-profile-section], form[data-profile-identity], form[data-document-inputs]';
document.querySelectorAll(inputForms).forEach(setupResidentInputs);

function labelFor(field) {
    const label = field.id ? document.querySelector(`label[for="${CSS.escape(field.id)}"]`) : null;
    return (label?.textContent ?? field.getAttribute('aria-label') ?? field.name ?? 'This field').replace(/\s*\*\s*$/, '').trim();
}

function linkMessage(field, index) {
    const holder = field.closest('[data-identity-field], .rr-question, .ui-field, .pf-field, .form-field, .mb-3, .sv-field, td, fieldset') ?? field.parentElement;
    const message = feedbackFor(field) ?? holder?.querySelector('.invalid-feedback');
    if (!message) return null;
    if (!message.id) message.id = `${field.id || 'field'}-error-${index}`;
    const describedBy = new Set((field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean));
    describedBy.add(message.id);
    field.setAttribute('aria-describedby', [...describedBy].join(' '));
    return message.textContent.trim();
}

function feedbackFor(field) {
    const ids = (field.getAttribute('aria-describedby') ?? '').split(/\s+/);
    return ids.map(id => document.getElementById(id)).find(node => node?.classList.contains('invalid-feedback'));
}

// A server error belongs to the submitted value. Leave other fields and native
// validation alone until the user edits them or submits again.
function watchServerErrors(form, fields) {
    for (const field of fields) {
        const clear = () => {
            if (!field.classList.contains('is-invalid')) return;
            if (field.type === 'email' && field.value.trim().toLowerCase() === field.defaultValue.trim().toLowerCase()) return;

            field.classList.remove('is-invalid');
            field.removeAttribute('aria-invalid');
            delete field.dataset.errorMessage;
            const error = feedbackFor(field);
            const errorId = error?.id;
            error?.remove();
            const profile = document.querySelector('[data-profile-errors], [data-validation-summary]');
            const key = field.name.replace(/\[([^\]]+)\]/g, '.$1');
            if (profile) {
                profile.querySelectorAll('[data-error-for]').forEach(item => {
                    if (item.dataset.errorFor === key) item.remove();
                });
                if (!profile.querySelector('li')) profile.remove();
            }
            const hints = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(id => id && id !== errorId);
            if (hints.length) field.setAttribute('aria-describedby', hints.join(' '));
            else field.removeAttribute('aria-describedby');

            const summary = form.querySelector('.form-error-summary');
            if (summary) {
                summary.querySelector(`a[href="#${CSS.escape(field.id)}"]`)?.closest('li')?.remove();
                const remaining = summary.querySelectorAll('li').length;
                if (remaining) summary.querySelector('.form-error-summary-title').textContent = errorSummaryTitle(remaining);
                else summary.remove();
            }
            if (!form.querySelector('.is-invalid')) document.querySelector('[data-registration-errors]')?.remove();
        };
        field.addEventListener('input', clear);
        field.addEventListener('change', clear);
        if (field.name === 'password') form.elements.namedItem('password_confirmation')?.addEventListener('input', clear);
    }
}

function showValidation() {
    const forms = [...document.querySelectorAll('form')].filter((form) => form.querySelector('.is-invalid'));
    forms.forEach((form, formIndex) => {
        const fields = [...form.querySelectorAll('input.is-invalid, select.is-invalid, textarea.is-invalid')];
        if (form.matches(inputForms)) watchServerErrors(form, fields.filter(field => !form.hasAttribute('data-document-inputs') || field.closest('.rr-question')));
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
