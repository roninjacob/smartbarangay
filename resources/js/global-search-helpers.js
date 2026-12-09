// Pure helpers for the admin top-bar search. No DOM or network access here, so they are unit-tested in tests/Js.

export const MIN_LENGTH = 2;
export const MAX_LENGTH = 100;
export const DEBOUNCE_MS = 250;
export const RECENT_KEY = 'smartbarangay.recentSearches';
export const RECENT_LIMIT = 5;

/** Trimmed, inner spaces collapsed, at most 100 characters (the server applies the same rule). */
export function normalizeTerm(value) {
    return String(value ?? '').replace(/\s+/g, ' ').trim().slice(0, MAX_LENGTH);
}

export function shouldSuggest(term) {
    return normalizeTerm(term).length >= MIN_LENGTH;
}

/** Calls fn once, `wait` ms after the last call; cancel() drops a pending call. Timers are injectable for tests. */
export function createDebouncer(fn, wait = DEBOUNCE_MS, timers = { set: (callback, ms) => setTimeout(callback, ms), clear: (id) => clearTimeout(id) }) {
    let id = null;

    return {
        call(...args) {
            if (id !== null) timers.clear(id);
            id = timers.set(() => { id = null; fn(...args); }, wait);
        },
        cancel() {
            if (id !== null) timers.clear(id);
            id = null;
        },
        get pending() { return id !== null; },
    };
}

/**
 * Keeps only the newest request: begin() aborts the previous one and returns a fresh AbortSignal plus an
 * isCurrent() check, so a slow, older response can never replace newer suggestions.
 */
export function createRequestGate(makeController = () => new AbortController()) {
    let controller = null;
    let sequence = 0;

    return {
        begin() {
            controller?.abort();
            controller = makeController();
            const mine = ++sequence;
            return { signal: controller.signal, isCurrent: () => mine === sequence };
        },
        abort() {
            controller?.abort();
            controller = null;
            sequence++;
        },
    };
}

/**
 * Splits text into plain and matched parts for every typed word (2+ characters), case-insensitive. The caller
 * renders parts with textContent, so no HTML from the server or the user is ever interpreted.
 */
export function highlightParts(text, term) {
    const value = String(text ?? '');
    const words = normalizeTerm(term).toLowerCase().split(' ').filter((word) => word.length >= MIN_LENGTH);
    if (value === '' || words.length === 0) return value === '' ? [] : [{ text: value, match: false }];
    const lower = value.toLowerCase();
    const marks = new Array(value.length).fill(false);
    for (const word of words) {
        let from = lower.indexOf(word);
        while (from !== -1) {
            marks.fill(true, from, from + word.length);
            from = lower.indexOf(word, from + word.length);
        }
    }
    const parts = [];
    for (let index = 0; index < value.length; index++) {
        const last = parts[parts.length - 1];
        if (last && last.match === marks[index]) last.text += value[index];
        else parts.push({ text: value[index], match: marks[index] });
    }

    return parts;
}

/** The next active option for Up/Down: wraps around; -1 (nothing active) moves to the first or last option. */
export function nextIndex(current, count, delta) {
    if (!Number.isInteger(count) || count <= 0) return -1;
    if (!Number.isInteger(current) || current < 0) return delta < 0 ? count - 1 : 0;

    return (current + delta + count) % count;
}

/** Every option in display order, with its group, for keyboard movement and aria-activedescendant. */
export function flattenGroups(groups) {
    if (!Array.isArray(groups)) return [];

    return groups.flatMap((group) => (Array.isArray(group?.items) ? group.items : [])
        .filter((item) => item && typeof item.url === 'string' && typeof item.title === 'string')
        .map((item) => ({ ...item, group: group.key })));
}

/** The screen-reader count after suggestions load. */
export function countLabel(total) {
    const count = Number.isInteger(total) && total > 0 ? total : 0;
    if (count === 0) return 'No results';

    return `${count} ${count === 1 ? 'result' : 'results'}`;
}

/** Ctrl+K / Cmd+K anywhere, or "/" when the person is not typing in a field. */
export function isSearchShortcut(event) {
    if (!event || event.altKey) return false;
    const key = String(event.key ?? '').toLowerCase();
    if (key === 'k' && (event.ctrlKey || event.metaKey) && !event.shiftKey) return true;
    if (key !== '/' || event.ctrlKey || event.metaKey) return false;
    const target = event.target;
    const tag = String(target?.tagName ?? '').toUpperCase();

    return !(target?.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag));
}

/** Recent searches from localStorage; storage may be missing, full or blocked, so every access is guarded. */
export function readRecent(storage) {
    try {
        const parsed = JSON.parse(storage?.getItem(RECENT_KEY) ?? '[]');
        return Array.isArray(parsed) ? parsed.filter((term) => typeof term === 'string' && shouldSuggest(term)).slice(0, RECENT_LIMIT) : [];
    } catch {
        return [];
    }
}

export function saveRecent(storage, term) {
    const clean = normalizeTerm(term);
    if (!shouldSuggest(clean)) return readRecent(storage);
    const list = [clean, ...readRecent(storage).filter((item) => item.toLowerCase() !== clean.toLowerCase())].slice(0, RECENT_LIMIT);
    try {
        storage?.setItem(RECENT_KEY, JSON.stringify(list));
    } catch {
        // Private browsing or a full quota: recent searches are a convenience only.
    }

    return list;
}

export function clearRecent(storage) {
    try {
        storage?.removeItem(RECENT_KEY);
    } catch {
        // Nothing to clear when storage is unavailable.
    }

    return [];
}
