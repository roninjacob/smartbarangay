// Pure helpers for the idle sign-out warning. No DOM or network access here, so they are unit-tested in tests/Js.

/** What to show now and how long to wait before looking again, for a deadline in milliseconds. */
export function idlePlan(now, deadline, warningMs) {
    const left = deadline - now;
    if (left <= 0) return { state: 'ended', wait: 0 };
    if (left <= warningMs) return { state: 'warn', wait: Math.min(1000, left) };

    return { state: 'active', wait: left - warningMs };
}

/** "2 minutes", "1 minute 5 seconds" or "40 seconds". */
export function timeLeft(ms) {
    const total = Math.max(0, Math.ceil(ms / 1000));
    const minutes = Math.floor(total / 60);
    const seconds = total % 60;
    const part = (value, word) => `${value} ${word}${value === 1 ? '' : 's'}`;
    if (minutes === 0) return part(seconds, 'second');

    return seconds === 0 ? part(minutes, 'minute') : `${part(minutes, 'minute')} ${part(seconds, 'second')}`;
}

/** The later deadline when another tab shared a usable one; a missing, invalid or far-future value is ignored. */
export function sharedDeadline(current, value, now, timeoutMs) {
    const shared = Number(value);
    if (!value || !Number.isFinite(shared) || shared > now + timeoutMs + 5000) return current;

    return Math.max(current, shared);
}

/** Sign-in address after a session ended: same-site only, with the reason when it was inactivity. */
export function signInUrl(login, origin, idle) {
    const url = new URL(login, origin);
    if (url.origin !== origin) return `${origin}/login`;
    if (idle) url.searchParams.set('signed_out', 'idle');

    return url.href;
}
