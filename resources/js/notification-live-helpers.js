// Pure helpers for live notification updates. No DOM or network access here, so they are unit-tested in tests/Js.

export const BASE_INTERVAL_MS = 30000;
export const MAX_INTERVAL_MS = 5 * 60 * 1000;

/** Delay before the next poll: 30 s normally, doubling after each consecutive error, capped at 5 minutes. */
export function nextDelay(failures, base = BASE_INTERVAL_MS, max = MAX_INTERVAL_MS) {
    const count = Number.isInteger(failures) && failures > 0 ? Math.min(failures, 10) : 0;

    return Math.min(base * (2 ** count), max);
}

/** Items created after `since` that were not shown yet, oldest first (the server lists newest first, which breaks ties). */
export function newItems(items, since, seenIds = new Set()) {
    const sinceTime = Date.parse(since);
    if (!Array.isArray(items)) return [];

    return items
        .map((item, index) => ({ item, index }))
        .filter(({ item }) => item && typeof item.id === 'string' && !seenIds.has(item.id)
            && Number.isFinite(Date.parse(item.created_at)) && (!Number.isFinite(sinceTime) || Date.parse(item.created_at) > sinceTime))
        .sort((a, b) => (Date.parse(a.item.created_at) - Date.parse(b.item.created_at)) || (b.index - a.index))
        .map(({ item }) => item);
}

/** The reservation id of the current page, for admin/resident reservation and request-status pages; otherwise null. */
export function reservationIdFromPath(pathname) {
    const match = /^\/(?:admin|resident)\/(?:reservations|request-status)\/(\d+)\/?$/.exec(String(pathname ?? ''));

    return match ? Number(match[1]) : null;
}

/** True when one of the new items belongs to the reservation shown on this page. */
export function matchesReservation(items, reservationId) {
    return Number.isInteger(reservationId) && Array.isArray(items)
        && items.some((item) => item && item.reservation_id === reservationId);
}

/** Label for the bell badge. */
export function badgeLabel(count) {
    const value = Number.isInteger(count) && count > 0 ? count : 0;

    return value > 99 ? '99+' : String(value);
}

/**
 * Polls only while the document is visible. Stops when hidden, restarts on visible, backs off on errors.
 * Dependencies are injected so the behavior can be tested without a browser.
 */
export function createPoller({ fetchSummary, onSummary, doc, setTimer = setTimeout, clearTimer = clearTimeout, base = BASE_INTERVAL_MS }) {
    let timer = null;
    let failures = 0;
    let stopped = false;
    let inFlight = false;

    const clear = () => {
        if (timer !== null) clearTimer(timer);
        timer = null;
    };
    const schedule = () => {
        clear();
        if (!stopped && doc.visibilityState === 'visible') timer = setTimer(tick, nextDelay(failures, base));
    };
    async function tick() {
        timer = null;
        if (stopped || inFlight || doc.visibilityState !== 'visible') return;
        inFlight = true;
        try {
            onSummary(await fetchSummary());
            failures = 0;
        } catch {
            failures += 1;
        } finally {
            inFlight = false;
            schedule();
        }
    }
    const onVisibility = () => {
        if (doc.visibilityState === 'visible') {
            schedule();
        } else {
            clear();
        }
    };

    doc.addEventListener('visibilitychange', onVisibility);
    schedule();

    return {
        tick,
        stop() {
            stopped = true;
            clear();
            doc.removeEventListener('visibilitychange', onVisibility);
        },
        get failures() { return failures; },
        get scheduled() { return timer !== null; },
    };
}

export const MAX_TOASTS = 3;

/**
 * The toasts to show for one poll: every new item when there are at most `max`, otherwise the newest `max - 1`
 * items plus one summary toast, so a burst never fills the screen.
 */
export function toastPlan(items, max = MAX_TOASTS) {
    const list = Array.isArray(items) ? items : [];
    if (list.length <= max) return list.map((item) => ({ title: item.title, message: item.message }));
    const shown = list.slice(-(max - 1));
    const more = list.length - shown.length;

    return [
        { title: `${more} more notifications`, message: 'Open the bell to see them all.' },
        ...shown.map((item) => ({ title: item.title, message: item.message })),
    ];
}

/** How many of the oldest toasts to close so that, after adding one, at most `max` are on screen. */
export function toastsToClose(current, max = MAX_TOASTS) {
    const count = Number.isInteger(current) && current > 0 ? current : 0;

    return Math.max(0, count + 1 - max);
}
