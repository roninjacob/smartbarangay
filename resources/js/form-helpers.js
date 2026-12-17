// Pure helpers for the shared form behaviour (forms.js, 06H). DOM-free so node --test can check them.

/** Forms that get the busy state: anything that changes data (POST, with or without a _method override). */
export function isLockableForm({ method = 'get', target = '', optOut = false, handledElsewhere = false } = {}) {
    if (optOut || handledElsewhere) return false;
    if (String(target).toLowerCase() === '_blank') return false;
    return String(method).toLowerCase() === 'post';
}

/** The words on the button while the form is being sent. An explicit data-saving-label always wins. */
export function busyLabel(explicit, spoofedMethod = '') {
    if (explicit) return explicit;
    switch (String(spoofedMethod).toUpperCase()) {
        case 'PUT':
        case 'PATCH':
            return 'Saving…';
        case 'DELETE':
            return 'Removing…';
        default:
            return 'Submitting…';
    }
}

/** Only real page changes need the unsaved-changes question: not new tabs, downloads, same-page anchors or other links' modifiers. */
export function leavesPage({ href = '', currentHref = '', target = '', download = false, modified = false } = {}) {
    if (!href || download || modified || String(target).toLowerCase() === '_blank') return false;
    if (/^(mailto|tel|javascript):/i.test(href)) return false;
    try {
        const next = new URL(href, currentHref);
        const current = new URL(currentHref);
        return !(next.origin === current.origin && next.pathname === current.pathname && next.search === current.search && next.hash !== '');
    } catch {
        return false;
    }
}

/** Long forms get an error summary at the top when more than one field is wrong. */
export function needsErrorSummary(invalidCount, fieldCount, forced = false) {
    if (invalidCount === 0) return false;
    return forced || (invalidCount >= 2 && fieldCount >= 6);
}

export function errorSummaryTitle(count) {
    return count === 1 ? 'Please fix 1 field before saving.' : `Please fix ${count} fields before saving.`;
}
