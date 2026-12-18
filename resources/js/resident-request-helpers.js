// Pure helpers ng resident-requests.js, hiwalay para ma-import ng node --test nang walang DOM.

/** "1.2 MB" o "640 KB"; empty string kapag wala o invalid ang size. */
export function formatFileSize(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return '';
    if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** True kapag nasa search text ng service ang bawat salita ng query. */
export function matchesServiceSearch(text, query) {
    const words = String(query ?? '').trim().toLowerCase().split(/\s+/).filter(Boolean);
    const haystack = String(text ?? '').toLowerCase();
    return words.every((word) => haystack.includes(word));
}
