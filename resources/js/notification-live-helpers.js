// Pure helpers para sa live na notification updates. Walang DOM o network, kaya may unit tests sa tests/Js.

export const BASE_INTERVAL_MS = 30000;
export const MAX_INTERVAL_MS = 5 * 60 * 1000;

/**
 * Hintay bago ang susunod na poll: 30 s karaniwan, dumodoble bawat sunod-sunod na error, hanggang 5 minutes.
 */
export function nextDelay(failures, base = BASE_INTERVAL_MS, max = MAX_INTERVAL_MS) {
    const count = Number.isInteger(failures) && failures > 0 ? Math.min(failures, 10) : 0;

    return Math.min(base * (2 ** count), max);
}

/**
 * Items na ginawa pagkatapos ng `since` na hindi pa naipapakita, pinakaluma muna (pinakabago muna ang
 * listahan ng server).
 */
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

/**
 * Reservation id ng page, para sa reservation at request-status pages ng admin/resident; kung hindi, null.
 */
export function reservationIdFromPath(pathname) {
    const match = /^\/(?:admin|resident)\/(?:reservations|request-status)\/(\d+)\/?$/.exec(String(pathname ?? ''));

    return match ? Number(match[1]) : null;
}

/** True kapag may bagong item para sa reservation na nasa page. */
export function matchesReservation(items, reservationId) {
    return Number.isInteger(reservationId) && Array.isArray(items)
        && items.some((item) => item && item.reservation_id === reservationId);
}

/** Label ng bell badge. */
export function badgeLabel(count) {
    const value = Number.isInteger(count) && count > 0 ? count : 0;

    return value > 99 ? '99+' : String(value);
}

/**
 * Nagpo-poll lang habang kita ang page. Tumitigil kapag nakatago, nagsisimula ulit kapag kita, at bumabagal
 * kapag may error. Naka-inject ang dependencies para ma-test nang walang browser.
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
 * Toasts na ipapakita sa isang poll: lahat ng bago kapag hanggang `max`, kung hindi ay ang pinakabagong `max
 * - 1` at isang summary toast, para hindi mapuno ang screen.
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

/** Ilan sa pinakalumang toasts ang isasara para pagkatapos magdagdag, hanggang `max` lang ang nasa screen. */
export function toastsToClose(current, max = MAX_TOASTS) {
    const count = Number.isInteger(current) && current > 0 ? current : 0;

    return Math.max(0, count + 1 - max);
}
