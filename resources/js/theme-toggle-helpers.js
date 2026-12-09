// Pure helpers for the light/dark toggle; DOM-free so they can be unit tested.
export const THEME_STORAGE_KEY = 'smartbarangay-theme';

export function normalizeTheme(value) {
    return value === 'dark' ? 'dark' : 'light';
}

export function nextTheme(current) {
    return normalizeTheme(current) === 'dark' ? 'light' : 'dark';
}

// Only the theme value, the CSRF token and the PUT override are sent; the server accepts nothing else.
export function preferenceFormData(theme, token) {
    return { theme_preference: normalizeTheme(theme), _token: String(token ?? ''), _method: 'PUT' };
}

// The error pages (resources/views/errors/shell.blade.php) cannot ask the server for a signed-in user's theme, so the
// app keeps a copy of the account theme in this browser. Their inline script follows this same order.
export const ACCOUNT_THEME_STORAGE_KEY = 'smartbarangay-account-theme';

export function errorPageTheme(accountTheme, browserTheme, prefersDark) {
    for (const value of [accountTheme, browserTheme]) {
        if (value === 'light' || value === 'dark') return value;
    }
    return prefersDark ? 'dark' : 'light';
}
