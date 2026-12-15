// Pure helpers for an open conversation, unit-tested in tests/Js.

/** Messages the page does not show yet, oldest first. Anything malformed is ignored. */
export function messagesToAdd(messages, lastId) {
    if (!Array.isArray(messages)) return [];

    return messages.filter((message) => message && Number.isInteger(message.id) && message.id > lastId && Array.isArray(message.parts))
        .sort((a, b) => a.id - b.id);
}

const GROUP_MS = 5 * 60 * 1000;

/**
 * True when a message needs its own name and time: the first one, another sender, another day, or more than
 * 5 minutes after its group started. `previous` is the message above it. Same rule as MessageThreadPresenter.
 */
export function startsGroup(previous, message) {
    return !previous || previous.author !== message.author || previous.day !== message.day
        || !(Date.parse(message.iso) - Date.parse(previous.group) <= GROUP_MS);
}

/** The calendar day in Philippine time, for example "2026-12-15". */
export function manilaDay(date) {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(date);
}

/** "Today", "Yesterday" or "Dec 15, 2026" for a day key, given today's key. */
export function dayLabel(day, today) {
    const time = Date.parse(`${day}T00:00:00Z`);
    const distance = Math.round((Date.parse(`${today}T00:00:00Z`) - time) / 86400000);
    if (distance === 0) return 'Today';
    if (distance === 1) return 'Yesterday';

    return new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric', year: 'numeric' }).format(time);
}

/** Whether the reader is at the newest message, with some slack. */
export function isNearBottom({ scrollTop, clientHeight, scrollHeight }, slack = 48) {
    return scrollHeight - scrollTop - clientHeight <= slack;
}

/** The counter text, whether the limit is near (last 10%), and whether there is nothing to send. */
export function bodyState(value, max) {
    return { label: `${value.length} / ${max}`, near: value.length >= max * 0.9, empty: value.trim() === '' };
}

/** Ctrl + Enter, or Cmd + Enter on a Mac. A plain Enter starts a new line. */
export function isSendShortcut({ key, ctrlKey = false, metaKey = false, isComposing = false }) {
    return key === 'Enter' && (ctrlKey || metaKey) && !isComposing;
}

/** A link is followed only when it points to this website; everything else is plain text. */
export function ownSiteLink(href, origin) {
    try {
        const url = new URL(href);

        return url.origin === origin ? url.href : null;
    } catch {
        return null;
    }
}
