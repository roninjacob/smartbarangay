import { prefersReducedMotion } from './motion';

// Toasts: iisang itsura at behaviour ang flash toasts galing sa server at live notification toasts. Pumapasok
// ang toast, nawawala ang success pagkatapos ng 4.2s (6s kapag reduced motion), nananatili ang error hanggang
// isara. Hindi nawawala habang naka-hover o naka-focus.
const HIDE_MS = 4200;
const HIDE_REDUCED_MS = 6000;
const LEAVE_MS = 450;

export function toastRegion(doc = document) {
    let region = doc.getElementById('ui-toasts');
    if (!region) {
        region = doc.createElement('div');
        region.id = 'ui-toasts';
        region.className = 'ui-toasts';
        doc.body.append(region);
    }

    return region;
}

export function closeToast(toast) {
    toast.dataset.toastClosing = '';
    toast.classList.remove('is-shown');
    window.setTimeout(() => toast.remove(), prefersReducedMotion() ? 0 : LEAVE_MS);
}

export function presentToast(toast) {
    const persist = toast.hasAttribute('data-toast-persist');
    const delay = prefersReducedMotion() ? HIDE_REDUCED_MS : HIDE_MS;
    let timer;
    const schedule = () => { if (!persist) timer = window.setTimeout(() => closeToast(toast), delay); };
    toast.querySelector('[data-toast-close]')?.addEventListener('click', () => { window.clearTimeout(timer); closeToast(toast); });
    toast.addEventListener('mouseenter', () => window.clearTimeout(timer));
    toast.addEventListener('focusin', () => window.clearTimeout(timer));
    toast.addEventListener('mouseleave', schedule);
    requestAnimationFrame(() => requestAnimationFrame(() => toast.classList.add('is-shown')));
    schedule();
}

function icon(name) {
    const paths = { check: 'M5 12.5l4.5 4.5L19 7', close: 'M6 6l12 12 M18 6 6 18', bell: 'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z M10 21h4' };
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'app-icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', paths[name]);
    svg.append(path);
    return svg;
}

// Gumagawa ng toast gamit lang ang text nodes (hindi HTML galing sa server) at ipinapakita ito.
export function showToast({ title, message, icon: iconName = 'check' }) {
    const toast = document.createElement('div');
    toast.className = 'ui-toast is-success';
    toast.setAttribute('role', 'status');
    toast.dataset.toast = '';
    const badge = document.createElement('span');
    badge.className = 'ui-toast-icon';
    badge.setAttribute('aria-hidden', 'true');
    badge.append(icon(iconName));
    const text = document.createElement('div');
    text.className = 'ui-toast-text';
    const bold = document.createElement('b');
    bold.textContent = title;
    const small = document.createElement('small');
    small.textContent = message;
    text.append(bold, small);
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'ui-toast-close';
    close.dataset.toastClose = '';
    close.setAttribute('aria-label', 'Close notification');
    close.append(icon('close'));
    toast.append(badge, text, close);
    toastRegion().append(toast);
    presentToast(toast);

    return toast;
}

document.querySelectorAll('#ui-toasts [data-toast]').forEach(presentToast);
