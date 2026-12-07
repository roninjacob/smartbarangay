// Pure helpers of resident-requests.js, kept apart so node --test can import them without a DOM.

/** "1.2 MB" or "640 KB"; an empty string for a missing or invalid size. */
export function formatFileSize(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return '';
    if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** True when every word of the query appears in the service's lower-case search text. */
export function matchesServiceSearch(text, query) {
    const words = String(query ?? '').trim().toLowerCase().split(/\s+/).filter(Boolean);
    const haystack = String(text ?? '').toLowerCase();
    return words.every((word) => haystack.includes(word));
}
