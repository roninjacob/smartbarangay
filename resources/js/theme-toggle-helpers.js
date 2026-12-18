// Pure helpers para sa light/dark toggle; walang DOM para ma-unit test.
export const THEME_STORAGE_KEY = 'smartbarangay-theme';

export function normalizeTheme(value) {
    return value === 'dark' ? 'dark' : 'light';
}

export function nextTheme(current) {
    return normalizeTheme(current) === 'dark' ? 'light' : 'dark';
}

// Theme value, CSRF token at PUT override lang ang pinapadala; wala nang ibang tinatanggap ang server.
export function preferenceFormData(theme, token) {
    return { theme_preference: normalizeTheme(theme), _token: String(token ?? ''), _method: 'PUT' };
}

// Hindi makakapagtanong sa server ang error pages (resources/views/errors/shell.blade.php) tungkol sa theme
// ng user, kaya may kopya ng account theme sa browser na ito. Parehong order ang sinusunod ng inline script
// nila.
export const ACCOUNT_THEME_STORAGE_KEY = 'smartbarangay-account-theme';

export function errorPageTheme(accountTheme, browserTheme, prefersDark) {
    for (const value of [accountTheme, browserTheme]) {
        if (value === 'light' || value === 'dark') return value;
    }
    return prefersDark ? 'dark' : 'light';
}
