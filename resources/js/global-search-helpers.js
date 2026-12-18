// Pure helpers para sa top-bar search ni admin. Walang DOM o network, kaya may unit tests sa tests/Js.

export const MIN_LENGTH = 2;
export const MAX_LENGTH = 100;
export const DEBOUNCE_MS = 250;
export const RECENT_KEY = 'smartbarangay.recentSearches';
export const RECENT_LIMIT = 5;

/** Trimmed, isang space lang sa pagitan, hanggang 100 characters (parehong rule sa server). */
export function normalizeTerm(value) {
    return String(value ?? '').replace(/\s+/g, ' ').trim().slice(0, MAX_LENGTH);
}

export function shouldSuggest(term) {
    return normalizeTerm(term).length >= MIN_LENGTH;
}

/**
 * Tinatawag ang fn nang isang beses, `wait` ms pagkatapos ng huling tawag; kina-cancel ng cancel() ang
 * naghihintay. Napapalitan ang timers para sa tests.
 */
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
 * Pinakabagong request lang ang tinatago: ina-abort ng begin() ang nauna at nagbibigay ng bagong AbortSignal
 * at isCurrent() check, kaya hindi mapapalitan ng mabagal na lumang response ang bagong suggestions.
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
 * Hinahati ang text sa plain at tugmang parts para sa bawat tinype na salita (2+ characters), hindi
 * case-sensitive. textContent ang gamit ng tumatawag, kaya walang HTML na mai-interpret galing sa server o
 * user.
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

/** Susunod na active option para sa Up/Down: umiikot; ang -1 (walang active) ay papunta sa una o huli. */
export function nextIndex(current, count, delta) {
    if (!Number.isInteger(count) || count <= 0) return -1;
    if (!Number.isInteger(current) || current < 0) return delta < 0 ? count - 1 : 0;

    return (current + delta + count) % count;
}

/** Lahat ng option ayon sa order, kasama ang group, para sa keyboard at aria-activedescendant. */
export function flattenGroups(groups) {
    if (!Array.isArray(groups)) return [];

    return groups.flatMap((group) => (Array.isArray(group?.items) ? group.items : [])
        .filter((item) => item && typeof item.url === 'string' && typeof item.title === 'string')
        .map((item) => ({ ...item, group: group.key })));
}

/** Bilang para sa screen reader pagkatapos mag-load ng suggestions. */
export function countLabel(total) {
    const count = Number.isInteger(total) && total > 0 ? total : 0;
    if (count === 0) return 'No results';

    return `${count} ${count === 1 ? 'result' : 'results'}`;
}

/** Ctrl+K / Cmd+K kahit saan, o "/" kapag hindi nagta-type sa field. */
export function isSearchShortcut(event) {
    if (!event || event.altKey) return false;
    const key = String(event.key ?? '').toLowerCase();
    if (key === 'k' && (event.ctrlKey || event.metaKey) && !event.shiftKey) return true;
    if (key !== '/' || event.ctrlKey || event.metaKey) return false;
    const target = event.target;
    const tag = String(target?.tagName ?? '').toUpperCase();

    return !(target?.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag));
}

/**
 * Recent searches galing sa localStorage; puwedeng wala, puno o blocked ang storage, kaya naka-guard ang
 * bawat access.
 */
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
        // Private browsing o puno ang quota: dagdag na tulong lang ang recent searches.
    }

    return list;
}

export function clearRecent(storage) {
    try {
        storage?.removeItem(RECENT_KEY);
    } catch {
        // Walang lilinisin kapag walang storage.
    }

    return [];
}
