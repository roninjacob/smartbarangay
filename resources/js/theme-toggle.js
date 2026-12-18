import { ACCOUNT_THEME_STORAGE_KEY, THEME_STORAGE_KEY, nextTheme, normalizeTheme, preferenceFormData } from './theme-toggle-helpers';
import { prefersReducedMotion } from './motion';

// Light/dark toggle sa public at account pages. Sa account preference sine-save ng verified na user; sa
// browser naman ng guests.
const toggles = [...document.querySelectorAll('[data-theme-toggle]')];

function applyTheme(theme) {
    document.documentElement.setAttribute('data-bs-theme', theme);
    toggles.forEach((button) => button.setAttribute('aria-pressed', String(theme === 'dark')));
}

// Baka na-apply na ng head script ang theme na naka-save sa browser; ipinapakita ito sa buttons.
if (toggles.length) applyTheme(normalizeTheme(document.documentElement.getAttribute('data-bs-theme')));

// Kopya ng account theme ng naka-sign in na user para sa error pages, na hindi nagtatanong sa server.
function rememberAccountTheme(theme) {
    try { window.localStorage.setItem(ACCOUNT_THEME_STORAGE_KEY, normalizeTheme(theme)); } catch { /* walang storage */ }
}
if (toggles.some((button) => button.dataset.themeSaveUrl)) {
    rememberAccountTheme(document.documentElement.getAttribute('data-bs-theme'));
}

toggles.forEach((button) => {
    button.addEventListener('click', async () => {
        const previous = normalizeTheme(document.documentElement.getAttribute('data-bs-theme'));
        const theme = nextTheme(previous);
        // Cross-fade ng lahat ng kulay para sa isang switch lang (.theme-switching, 350ms, tinatanggal
        // pagkatapos ng 420ms); hindi kailanman sa page load, kaya walang flash.
        if (!prefersReducedMotion()) {
            document.documentElement.classList.add('theme-switching');
            window.setTimeout(() => document.documentElement.classList.remove('theme-switching'), 420);
        }
        applyTheme(theme);
        const saveUrl = button.dataset.themeSaveUrl;
        if (!saveUrl) {
            try {
                window.localStorage.setItem(THEME_STORAGE_KEY, theme);
                window.localStorage.removeItem(ACCOUNT_THEME_STORAGE_KEY); // ang pinakabagong pinili ang masusunod sa error pages
            } catch { /* walang storage: sa session lang */ }
            return;
        }
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        try {
            // Sinusundan ang redirect para maubos ng settings page ang one-time na "saved" message sa
            // background, para hindi na lumabas sa susunod na page.
            const response = await fetch(saveUrl, {
                method: 'POST', credentials: 'same-origin', redirect: 'follow',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'text/html' },
                body: new URLSearchParams(preferenceFormData(theme, token)),
            });
            if (!response.ok || !response.redirected) applyTheme(previous);
            else rememberAccountTheme(theme);
        } catch {
            applyTheme(previous);
        }
    });
});
