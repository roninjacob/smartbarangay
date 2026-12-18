import { leaveIfSignedOut } from './idle-timeout';
import { closeToast, showToast, toastRegion } from './toast';
import { badgeLabel, createPoller, matchesReservation, newItems, reservationIdFromPath, toastPlan, toastsToClose } from './notification-live-helpers';

// Live na notification updates para lang sa naka-sign in na pages: ang bell partial (authenticated layout)
// ang may data-notification-live. Walang bell sa guest at public pages, kaya walang nagpo-poll doon.
const root = document.querySelector('[data-notification-live]');

const TOAST_GAP_MS = 700;

function bellIcon() {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'app-icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', 'M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z M10 21h4');
    svg.append(path);

    return svg;
}

function showReservationBanner() {
    if (document.querySelector('[data-live-reservation-banner]')) return;
    const banner = document.createElement('div');
    banner.className = 'nf-live-banner';
    banner.setAttribute('role', 'status');
    banner.dataset.liveReservationBanner = '';
    const tile = document.createElement('span');
    tile.className = 'nf-icon';
    tile.append(bellIcon());
    const text = document.createElement('p');
    text.textContent = 'This request was updated. Reload to see the latest.';
    const reload = document.createElement('button');
    reload.type = 'button';
    reload.className = 'btn btn-sm btn-primary';
    reload.textContent = 'Reload';
    reload.addEventListener('click', () => window.location.reload());
    banner.append(tile, text, reload);
    const main = document.getElementById('main-content') ?? document.querySelector('main') ?? document.body;
    main.prepend(banner);
}

// Isa-isang lumalabas ang live toasts at hanggang tatlo lang: ang pinakaluma ang unang nagsasara.
let toastQueue = Promise.resolve();
function queueToast(toast) {
    toastQueue = toastQueue.then(() => new Promise((resolve) => {
        const open = [...toastRegion().querySelectorAll('[data-toast]:not([data-toast-persist], [data-toast-closing])')];
        open.slice(0, toastsToClose(open.length)).forEach(closeToast);
        showToast({ ...toast, icon: 'bell' });
        window.setTimeout(resolve, TOAST_GAP_MS);
    }));
}

function updateBell(count) {
    const bell = root.querySelector('#notification-bell');
    let badge = root.querySelector('.notification-count');
    if (count > 0) {
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'notification-count';
            badge.setAttribute('aria-hidden', 'true');
            bell?.append(badge);
        }
        badge.textContent = badgeLabel(count);
    } else {
        badge?.remove();
    }
    bell?.setAttribute('aria-label', `Notifications, ${count} unread`);
    const heading = root.querySelector('[data-notification-unread-label]');
    if (heading) heading.textContent = `${count} unread`;
}

/** Number sa Messages menu item, parehong markup ng components/app-navigation. */
function updateMessagesBadge({ count, label } = {}) {
    const link = document.querySelector('[data-nav-live="messages"]');
    if (!link || !Number.isInteger(count)) return;
    link.querySelector('[data-nav-badge]')?.remove();
    if (count < 1) return;
    const badge = document.createElement('span');
    badge.className = 'app-nav-badge';
    badge.dataset.navBadge = '';
    const number = document.createElement('span');
    number.setAttribute('aria-hidden', 'true');
    number.textContent = badgeLabel(count);
    const words = document.createElement('span');
    words.className = 'visually-hidden';
    words.textContent = `, ${count} ${label ?? ''}`;
    badge.append(number, words);
    link.append(badge);
}

if (root && root.dataset.summaryUrl) {
    let since = root.dataset.since;
    const seen = new Set();
    const reservationId = reservationIdFromPath(window.location.pathname);

    createPoller({
        doc: document,
        async fetchSummary() {
            const response = await fetch(root.dataset.summaryUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            leaveIfSignedOut(response);
            if (!response.ok) throw new Error(`Summary request failed (${response.status})`);

            return response.json();
        },
        onSummary(summary) {
            const count = Number.isInteger(summary?.unread) ? summary.unread : 0;
            updateBell(count);
            updateMessagesBadge(summary?.messages);
            const fresh = newItems(summary?.items, since, seen);
            fresh.forEach((item) => seen.add(item.id));
            toastPlan(fresh).forEach(queueToast);
            if (fresh.length) since = fresh[fresh.length - 1].created_at;
            if (matchesReservation(fresh, reservationId)) showReservationBanner();
        },
    });
}
