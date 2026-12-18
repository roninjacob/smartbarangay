// Pure helpers para sa unsaved-changes guard at local drafts (unsaved-guard.js). Walang DOM para ma-test ng
// node --test.

export const DRAFT_PREFIX = 'sb-draft:';
export const DRAFT_MAX_AGE_MS = 24 * 60 * 60 * 1000;
// Hindi kailanman binabasa ang passwords at files; sa page ang hidden fields, hindi sa nagta-type.
const SKIPPED_TYPES = new Set(['file', 'password', 'hidden', 'submit', 'button', 'reset', 'image']);

export function isTrackedField({ name = '', type = '' } = {}) {
    return name !== '' && name !== '_token' && name !== '_method' && !SKIPPED_TYPES.has(String(type).toLowerCase());
}

const isChoice = (control) => control.type === 'radio' || control.type === 'checkbox';
const isOff = (control) => control.matches?.(':disabled') ?? Boolean(control.disabled);

/** [key, control] pairs. May sariling key ang paulit-ulit na names at bawat choice ng radio group. */
export function trackedControls(controls) {
    const seen = new Map();

    return [...controls].filter(isTrackedField).map((control) => {
        const name = isChoice(control) ? `${control.name}=${control.value}` : control.name;
        const count = seen.get(name) ?? 0;
        seen.set(name, count + 1);

        return [`${name}#${count}`, control];
    });
}

/**
 * Mga sagot ng form bilang { key: text o true/false }. Hindi sinesend ang disabled na field, kaya walang
 * sagot ito.
 */
export function readFields(controls) {
    return Object.fromEntries(trackedControls(controls).map(([key, control]) => {
        if (isOff(control)) return [key, null];

        return [key, isChoice(control) ? control.checked : String(control.value)];
    }));
}

/**
 * Ibinabalik ang naka-save na sagot. Nauuna ang choices dahil puwedeng mag-enable o magpuno ng ibang fields
 * ang scripts kapag nagbago ang choice.
 */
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
 * Kung talagang nagbago ang isang form (o bahagi ng page). Hangga't hindi pa ginagamit ng tao, galing sa
 * script ang bawat palit kaya gumagalaw ang simula; pagkatapos noon, kinukumpara sa simula, at malinis ulit
 * kapag ibinalik ang value.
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

/** Ibang bahagi ng page na may unsaved changes. Hindi kasama ang form na sinesend. */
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

/** Tanong bago i-save ang ibang form, o null kapag walang ibang unsaved. */
export function saveQuestion(others) {
    if (!others.length) return null;

    return { title: `You have unsaved changes in ${sectionList(others)}. Save this anyway?`,
        detail: `Only this part will be saved. ${copyNote(others)}`, action: 'Save this', cancel: 'Go back', tone: 'primary' };
}

/** Tanong bago umalis sa page, o null kapag walang unsaved. */
export function leaveQuestion(sources) {
    if (!sources.length) return null;

    return { title: 'Leave without saving?', detail: `Your changes in ${sectionList(sources)} are not saved yet. ${copyNote(sources)}`,
        action: 'Leave page', cancel: 'Stay here', tone: 'danger' };
}

/**
 * Drafts ng isang tao sa browser na ito: { at, data, sent }. Puwedeng puno, blocked o sira ang storage, kaya
 * naka-guard ang bawat tawag at gumagana pa rin ang page kahit wala. Ang "sent" ay draft na na-submit na ang
 * form; sasabihin ng susunod na page kung na-save.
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
        /** Nawawala ang lumang drafts ng kahit sino sa browser na ito. */
        purge: () => keys(DRAFT_PREFIX).forEach((name) => guarded((storage) => { if (!usable(parse(storage.getItem(name)))) storage.removeItem(name); })),
        /**
         * Isang beses bawat page: tapos na ang submitted drafts kapag sinabi ng server, kung hindi ay iaalok
         * ulit.
         */
        settle: (saved) => keys(mine).forEach((name) => guarded((storage) => {
            const draft = parse(storage.getItem(name));
            if (!draft?.sent) return;
            if (saved) storage.removeItem(name);
            else storage.setItem(name, JSON.stringify({ ...draft, sent: false }));
        })),
    };
}
