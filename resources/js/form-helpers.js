// Pure helpers para sa shared form behaviour (forms.js). Walang DOM para ma-test ng node --test.

/** Forms na may busy state: lahat ng nagbabago ng data (POST, may _method override man o wala). */
export function isLockableForm({ method = 'get', target = '', optOut = false, handledElsewhere = false } = {}) {
    if (optOut || handledElsewhere) return false;
    if (String(target).toLowerCase() === '_blank') return false;
    return String(method).toLowerCase() === 'post';
}

/** Text ng button habang sinesend ang form. Laging masusunod ang data-saving-label kapag mayroon. */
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

/**
 * Totoong pag-alis lang sa page ang tinatanong ng unsaved-changes: hindi bagong tab, download, anchor sa
 * parehong page o link na may modifier.
 */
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

/** May error summary sa taas ang mahahabang form kapag higit isang field ang mali. */
export function needsErrorSummary(invalidCount, fieldCount, forced = false) {
    if (invalidCount === 0) return false;
    return forced || (invalidCount >= 2 && fieldCount >= 6);
}

export function errorSummaryTitle(count) {
    return count === 1 ? 'Please fix 1 field before saving.' : `Please fix ${count} fields before saving.`;
}
