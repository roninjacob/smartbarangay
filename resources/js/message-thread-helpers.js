// Pure helpers para sa bukas na conversation, may unit tests sa tests/Js.

/** Messages na hindi pa nakikita sa page, pinakaluma muna. Hindi pinapansin ang sira. */
export function messagesToAdd(messages, lastId) {
    if (!Array.isArray(messages)) return [];

    return messages.filter((message) => message && Number.isInteger(message.id) && message.id > lastId && Array.isArray(message.parts))
        .sort((a, b) => a.id - b.id);
}

const GROUP_MS = 5 * 60 * 1000;

/**
 * True kapag kailangan ng sariling pangalan at oras ng message: ang una, ibang sender, ibang araw, o lampas 5
 * minutes mula nang magsimula ang group. Ang `previous` ay ang message sa taas nito. Parehong rule ng
 * MessageThreadPresenter.
 */
export function startsGroup(previous, message) {
    return !previous || previous.author !== message.author || previous.day !== message.day
        || !(Date.parse(message.iso) - Date.parse(previous.group) <= GROUP_MS);
}

/** Petsa sa Manila time, halimbawa "2026-12-15". */
export function manilaDay(date) {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(date);
}

/** "Today", "Yesterday" o "Dec 15, 2026" para sa day key, kasama ang key ngayon. */
export function dayLabel(day, today) {
    const time = Date.parse(`${day}T00:00:00Z`);
    const distance = Math.round((Date.parse(`${today}T00:00:00Z`) - time) / 86400000);
    if (distance === 0) return 'Today';
    if (distance === 1) return 'Yesterday';

    return new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric', year: 'numeric' }).format(time);
}

/** Kung nasa pinakabagong message ang nagbabasa, may konting palugit. */
export function isNearBottom({ scrollTop, clientHeight, scrollHeight }, slack = 48) {
    return scrollHeight - scrollTop - clientHeight <= slack;
}

/** Text ng counter, kung malapit na sa limit (huling 10%), at kung walang ise-send. */
export function bodyState(value, max) {
    return { label: `${value.length} / ${max}`, near: value.length >= max * 0.9, empty: value.trim() === '' };
}

/** Ctrl + Enter, o Cmd + Enter sa Mac. Bagong linya ang simpleng Enter. */
export function isSendShortcut({ key, ctrlKey = false, metaKey = false, isComposing = false }) {
    return key === 'Enter' && (ctrlKey || metaKey) && !isComposing;
}

/** Sinusundan lang ang link kapag papunta sa website na ito; plain text ang iba. */
export function ownSiteLink(href, origin) {
    try {
        const url = new URL(href);

        return url.origin === origin ? url.href : null;
    } catch {
        return null;
    }
}
