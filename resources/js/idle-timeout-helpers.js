// Pure helpers para sa idle sign-out warning. Walang DOM o network, kaya may unit tests sa tests/Js.

/**
 * Ano ang ipapakita ngayon at gaano katagal maghihintay bago tumingin ulit, para sa deadline sa milliseconds.
 */
export function idlePlan(now, deadline, warningMs) {
    const left = deadline - now;
    if (left <= 0) return { state: 'ended', wait: 0 };
    if (left <= warningMs) return { state: 'warn', wait: Math.min(1000, left) };

    return { state: 'active', wait: left - warningMs };
}

/** "2 minutes", "1 minute 5 seconds" o "40 seconds". */
export function timeLeft(ms) {
    const total = Math.max(0, Math.ceil(ms / 1000));
    const minutes = Math.floor(total / 60);
    const seconds = total % 60;
    const part = (value, word) => `${value} ${word}${value === 1 ? '' : 's'}`;
    if (minutes === 0) return part(seconds, 'second');

    return seconds === 0 ? part(minutes, 'minute') : `${part(minutes, 'minute')} ${part(seconds, 'second')}`;
}

/**
 * Ang mas huling deadline kapag may ibang tab na nag-share ng valid; hindi pinapansin ang wala, invalid o
 * sobrang layong value.
 */
export function sharedDeadline(current, value, now, timeoutMs) {
    const shared = Number(value);
    if (!value || !Number.isFinite(shared) || shared > now + timeoutMs + 5000) return current;

    return Math.max(current, shared);
}

/**
 * Sign-in address pagkatapos matapos ang session: same-site lang, kasama ang reason kapag dahil walang
 * activity.
 */
export function signInUrl(login, origin, idle) {
    const url = new URL(login, origin);
    if (url.origin !== origin) return `${origin}/login`;
    if (idle) url.searchParams.set('signed_out', 'idle');

    return url.href;
}
