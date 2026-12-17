// Pure helpers for the unsaved-changes guard and the local drafts (unsaved-guard.js). DOM-free so node --test can check them.

export const DRAFT_PREFIX = 'sb-draft:';
export const DRAFT_MAX_AGE_MS = 24 * 60 * 60 * 1000;
// Passwords and files are never read; hidden fields belong to the page, not to the person typing.
const SKIPPED_TYPES = new Set(['file', 'password', 'hidden', 'submit', 'button', 'reset', 'image']);

export function isTrackedField({ name = '', type = '' } = {}) {
    return name !== '' && name !== '_token' && name !== '_method' && !SKIPPED_TYPES.has(String(type).toLowerCase());
}

const isChoice = (control) => control.type === 'radio' || control.type === 'checkbox';
const isOff = (control) => control.matches?.(':disabled') ?? Boolean(control.disabled);

/** [key, control] pairs. Repeated names and each choice of a radio group get their own key. */
export function trackedControls(controls) {
    const seen = new Map();

    return [...controls].filter(isTrackedField).map((control) => {
        const name = isChoice(control) ? `${control.name}=${control.value}` : control.name;
        const count = seen.get(name) ?? 0;
        seen.set(name, count + 1);

        return [`${name}#${count}`, control];
    });
}

/** The answers of a form as { key: text or true/false }. A disabled field is not sent, so it counts as no answer. */
export function readFields(controls) {
    return Object.fromEntries(trackedControls(controls).map(([key, control]) => {
        if (isOff(control)) return [key, null];

        return [key, isChoice(control) ? control.checked : String(control.value)];
    }));
}

/** Puts saved answers back. Choices go first because scripts may enable or fill other fields when a choice changes. */
export function writeFields(controls, saved, changed = () => {}) {
    const known = trackedControls(controls).filter(([key]) => saved[key] !== null && saved[key] !== undefined);
    known.filter(([, control]) => isChoice(control)).forEach(([key, control]) => {
        if (control.checked === saved[key]) return;
        control.checked = saved[key];
        if (control.checked || control.type === 'checkbox') changed(control);
    });
    known.filter(([, control]) => !isChoice(control)).forEach(([key, control]) => {
        if (String(control.value) === saved[key]) return;
        control.value = saved[key];
        changed(control);
    });
}

/**
 * Whether one form (or page part) really changed. Until the person first uses it, every change comes from a script,
 * so the starting point keeps moving; after that it is compared with the starting point, and changing a value back is clean again.
 */
export function trackChanges(read, { unsaved = false } = {}) {
    const snapshot = () => JSON.stringify(read());
    let start = snapshot();
    let touched = false;
    let alwaysUnsaved = unsaved;

    return {
        settle() { if (!touched) start = snapshot(); },
        touch() { if (!touched) { start = snapshot(); touched = true; } },
        edited() { touched = true; },
        saved(value = read()) { start = JSON.stringify(value); alwaysUnsaved = false; },
        dirty: () => alwaysUnsaved || (touched && snapshot() !== start),
    };
}

/** The other parts of the page with unsaved changes. The form being sent never counts against itself. */
export function otherUnsaved(sources, form = null) {
    return [...sources].filter((source) => (form === null || source.form !== form) && source.dirty());
}

function sectionList(sources) {
    const names = sources.map((source) => source.section);

    return names.length < 2 ? names.join('') : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;
}

const copyNote = (sources) => (sources.every((source) => source.keepsDraft)
    ? 'A copy stays in this browser for 24 hours, so you can restore it later.'
    : 'Those changes will be lost.');

/** The question before another form is saved, or null when nothing else is unsaved. */
export function saveQuestion(others) {
    if (!others.length) return null;

    return { title: `You have unsaved changes in ${sectionList(others)}. Save this anyway?`,
        detail: `Only this part will be saved. ${copyNote(others)}`, action: 'Save this', cancel: 'Go back', tone: 'primary' };
}

/** The question before leaving the page, or null when nothing is unsaved. */
export function leaveQuestion(sources) {
    if (!sources.length) return null;

    return { title: 'Leave without saving?', detail: `Your changes in ${sectionList(sources)} are not saved yet. ${copyNote(sources)}`,
        action: 'Leave page', cancel: 'Stay here', tone: 'danger' };
}

/**
 * Drafts of one person in this browser: { at, data, sent }. Storage may be full, blocked or broken, so every call is guarded
 * and the page works the same without it. "sent" marks a draft whose form was submitted; the next page tells whether it was saved.
 */
export function draftStore(getStorage, user, now = Date.now) {
    const guarded = (action, fallback = null) => { try { return action(getStorage()) ?? fallback; } catch { return fallback; } };
    const mine = `${DRAFT_PREFIX}${user}:`;
    const key = (path, name) => `${mine}${path}:${name}`;
    const parse = (text) => { try { return JSON.parse(text); } catch { return null; } };
    const usable = (draft) => Boolean(draft) && Number.isFinite(draft.at) && typeof draft.data === 'object' && draft.data !== null
        && draft.at <= now() && now() - draft.at < DRAFT_MAX_AGE_MS;
    const keys = (prefix) => guarded((storage) => Array.from({ length: storage.length }, (_, index) => storage.key(index))
        .filter((name) => name?.startsWith(prefix)), []);

    return {
        save: (path, name, data, sent = false) => guarded((storage) => { storage.setItem(key(path, name), JSON.stringify({ at: now(), data, sent })); return true; }, false),
        load: (path, name) => guarded((storage) => { const draft = parse(storage.getItem(key(path, name))); return usable(draft) ? draft : null; }),
        remove: (path, name) => guarded((storage) => storage.removeItem(key(path, name))),
        /** Old drafts of anyone on this browser go away. */
        purge: () => keys(DRAFT_PREFIX).forEach((name) => guarded((storage) => { if (!usable(parse(storage.getItem(name)))) storage.removeItem(name); })),
        /** Run once per page: submitted drafts are finished when the server said so, otherwise they are offered again. */
        settle: (saved) => keys(mine).forEach((name) => guarded((storage) => {
            const draft = parse(storage.getItem(name));
            if (!draft?.sent) return;
            if (saved) storage.removeItem(name);
            else storage.setItem(name, JSON.stringify({ ...draft, sent: false }));
        })),
    };
}
