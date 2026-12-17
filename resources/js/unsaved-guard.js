// Unsaved changes: each long form is watched on its own (data-unsaved="Section name"). Saving a form never asks about that form;
// leaving the page, or saving while another form has changes, asks in the app's own dialog. The browser's own "Leave site?" box is
// never used: closing, refreshing or going back keeps a draft in this browser instead (data-draft="name"), offered on return.
import { askConfirm } from './confirm-dialog';
import { leavesPage } from './form-helpers';
import { prefersReducedMotion } from './motion';
import { showToast } from './toast';
import { draftStore, leaveQuestion, otherUnsaved, readFields, saveQuestion, trackChanges, writeFields } from './unsaved-helpers';

const DRAFT_DELAY_MS = 400;
const template = document.querySelector('template[data-draft-banner]');
const path = window.location.pathname;
const sources = new Set();
const drafts = template ? draftStore(() => window.localStorage, template.dataset.draftUser) : null;

if (drafts) {
    drafts.purge();
    drafts.settle(document.querySelector('#ui-toasts .ui-toast.is-success') !== null);
}

/**
 * A page part that can have unsaved changes.
 * source: { section, dirty(), form?, keepsDraft? }
 */
export function watchUnsaved(source) {
    sources.add(source);
}

/** For scripts that open a page themselves: asks first when something is unsaved. */
export async function openPage(url) {
    const question = leaveQuestion(otherUnsaved(sources));
    if (question && !(await askConfirm(question))) return false;
    window.location.assign(url);

    return true;
}

/**
 * Keeps a draft of one page part and offers an earlier one.
 * part: { name, section, dirty(), read(), restore(data), same?(data), element }
 */
export function keepDraft(part) {
    if (!drafts) return { changed() {}, sent() {}, clear() {} };
    const same = part.same ?? ((data) => JSON.stringify(data) === JSON.stringify(part.read()));
    let timer;
    let banner = null;
    let sent = false;
    const write = () => {
        window.clearTimeout(timer);
        if (sent) return;
        if (part.dirty()) drafts.save(path, part.name, part.read());
        else if (!banner) drafts.remove(path, part.name);
    };
    const closeBanner = () => { banner?.remove(); banner = null; };

    const earlier = drafts.load(path, part.name);
    if (part.dirty()) write(); // shown again after a validation error: the form already holds the newest answers
    else if (earlier && !same(earlier.data)) {
        banner = showBanner(part.section, earlier.at, () => {
            closeBanner();
            part.restore(earlier.data);
            write();
            reveal(part.element);
            showToast({ title: 'Changes restored', message: `Check ${part.section}, then save.` });
        }, () => {
            closeBanner();
            drafts.remove(path, part.name);
            write();
        });
    } else drafts.remove(path, part.name);

    window.addEventListener('pagehide', write);
    document.addEventListener('visibilitychange', () => { if (document.hidden) write(); });
    window.addEventListener('pageshow', (event) => { if (event.persisted) sent = false; });

    return {
        changed() { sent = false; window.clearTimeout(timer); timer = window.setTimeout(write, DRAFT_DELAY_MS); },
        sent() { window.clearTimeout(timer); sent = true; drafts.save(path, part.name, part.read(), true); },
        clear() { window.clearTimeout(timer); closeBanner(); drafts.remove(path, part.name); },
    };
}

function showBanner(section, at, restore, discard) {
    const banner = template.content.firstElementChild.cloneNode(true);
    const time = new Date(at).toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
    banner.querySelector('[data-draft-section]').textContent = `${section} · ${time}`;
    banner.setAttribute('aria-label', `Unsaved changes in ${section}`);
    banner.querySelector('[data-draft-restore]').addEventListener('click', restore);
    banner.querySelector('[data-draft-discard]').addEventListener('click', () => { discard(); document.getElementById('main-content')?.focus({ preventScroll: true }); });
    document.getElementById('main-content').prepend(banner);

    return banner;
}

function reveal(element) {
    for (let details = element.closest('details'); details; details = details.parentElement.closest('details')) details.open = true;
    element.scrollIntoView({ block: 'center', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
    element.querySelector('input:not([type="hidden"]):not(:disabled):not([type="radio"]:not(:checked)), select:not(:disabled), textarea:not(:disabled)')?.focus({ preventScroll: true });
}

function watchForm(form) {
    const section = form.dataset.unsaved;
    const read = () => readFields(form.elements);
    // A form shown again after a validation error holds answers that are not saved yet.
    const changes = trackChanges(read, { unsaved: form.querySelector('.is-invalid') !== null });
    watchUnsaved({ section, form, dirty: changes.dirty, keepsDraft: Boolean(drafts) && 'draft' in form.dataset });
    const draft = 'draft' in form.dataset ? keepDraft({
        name: form.dataset.draft, section, dirty: changes.dirty, read, element: form,
        restore: (data) => {
            changes.touch();
            writeFields(form.elements, data, (control) => ['input', 'change'].forEach((type) => control.dispatchEvent(new Event(type, { bubbles: true }))));
        },
    }) : null;

    // The last moment before the person can change anything; whatever scripts did until now is the starting point.
    ['focusin', 'pointerdown', 'keydown'].forEach((type) => form.addEventListener(type, changes.touch, { capture: true }));
    ['input', 'change'].forEach((type) => form.addEventListener(type, () => { changes.edited(); draft?.changed(); }));
    window.addEventListener('pageshow', () => window.setTimeout(changes.settle));
    form.addEventListener('unsaved:sent', () => draft?.sent());
}

let started = false;
function start() {
    if (started) return;
    started = true;
    document.querySelectorAll('form[data-unsaved]').forEach(watchForm);
}
// After every page script has set its defaults, previews and steppers.
if (document.readyState === 'complete') start();
else ['DOMContentLoaded', 'load'].forEach((type) => (type === 'load' ? window : document).addEventListener(type, start));

const allowed = new WeakSet();

document.addEventListener('submit', async (event) => {
    const { target: form, submitter } = event;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.target === '_blank' || form.method === 'dialog' || 'unsavedSkip' in form.dataset) return;
    if (!allowed.delete(form)) {
        const others = otherUnsaved(sources, form);
        // Search, filters and Logout leave the page; every other form on the page saves something.
        const leaves = form.method === 'get' || !form.closest('main');
        const question = leaves ? leaveQuestion(others) : saveQuestion(others);
        if (question) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (await askConfirm(question)) {
                allowed.add(form);
                if (form.hasAttribute('data-confirm')) form.dataset.confirmed = '1'; // its own question was already answered
                form.requestSubmit(submitter ?? undefined);
            } else submitter?.focus();

            return;
        }
    }
    form.dispatchEvent(new CustomEvent('unsaved:sent'));
});

document.addEventListener('click', async (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || event.defaultPrevented || event.button !== 0) return;
    const leaves = leavesPage({
        href: link.getAttribute('href'), currentHref: window.location.href, target: link.getAttribute('target') ?? '',
        download: link.hasAttribute('download'), modified: event.metaKey || event.ctrlKey || event.shiftKey || event.altKey,
    });
    if (!leaves || !otherUnsaved(sources).length) return;
    event.preventDefault();
    if (!(await openPage(link.href))) link.focus();
});
