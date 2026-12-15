// Pure helpers for an open conversation, unit-tested in tests/Js.

/** Messages the page does not show yet, oldest first. Anything malformed is ignored. */
export function messagesToAdd(messages, lastId) {
    if (!Array.isArray(messages)) return [];

    return messages.filter((message) => message && Number.isInteger(message.id) && message.id > lastId && Array.isArray(message.parts))
        .sort((a, b) => a.id - b.id);
}

/** " 120 left." once 200 characters or fewer remain; the help text already states the limit. */
export function remainingText(length, max) {
    const left = max - length;

    return left <= 200 ? ` ${Math.max(0, left)} left.` : '';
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
