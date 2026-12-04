import { badgeLabel, createPoller, matchesReservation, newItems, reservationIdFromPath } from './notification-live-helpers';

// Live notification updates for signed-in pages only: the bell partial (authenticated layout) carries
// data-notification-live. Guest and public pages have no bell, so nothing polls there.
const root = document.querySelector('[data-notification-live]');

const TOAST_MS = 8000;

function toastRegion() {
    let region = document.getElementById('notification-toasts');
    if (!region) {
        region = document.createElement('div');
        region.id = 'notification-toasts';
        region.className = 'notification-toasts';
        region.setAttribute('role', 'status');
        region.setAttribute('aria-live', 'polite');
        document.body.append(region);
    }

    return region;
}

function showToast(item) {
    const toast = document.createElement('div');
    toast.className = 'notification-toast';
    const body = document.createElement('div');
    const title = document.createElement('strong');
    title.textContent = item.title;
    const message = document.createElement('p');
    message.textContent = item.message;
    body.append(title, message);
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('aria-label', 'Dismiss notification');
    const dismiss = () => toast.remove();
    close.addEventListener('click', dismiss);
    toast.append(body, close);
    toastRegion().append(toast);
    let hide = setTimeout(dismiss, TOAST_MS);
    // Keep it while the pointer or focus is on it.
    toast.addEventListener('mouseenter', () => clearTimeout(hide));
    toast.addEventListener('focusin', () => clearTimeout(hide));
    toast.addEventListener('mouseleave', () => { hide = setTimeout(dismiss, TOAST_MS); });
}

function showReservationBanner() {
    if (document.querySelector('[data-live-reservation-banner]')) return;
    const banner = document.createElement('div');
    banner.className = 'alert alert-info notification-live-banner';
    banner.setAttribute('role', 'status');
    banner.dataset.liveReservationBanner = '';
    const text = document.createElement('span');
    text.textContent = 'This request was updated. Reload to see the latest.';
    const reload = document.createElement('button');
    reload.type = 'button';
    reload.className = 'btn btn-sm btn-primary';
    reload.textContent = 'Reload';
    reload.addEventListener('click', () => window.location.reload());
    banner.append(text, reload);
    const main = document.getElementById('main-content') ?? document.querySelector('main') ?? document.body;
    main.prepend(banner);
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
            if (!response.ok) throw new Error(`Summary request failed (${response.status})`);

            return response.json();
        },
        onSummary(summary) {
            const count = Number.isInteger(summary?.unread) ? summary.unread : 0;
            updateBell(count);
            const fresh = newItems(summary?.items, since, seen);
            fresh.forEach((item) => {
                seen.add(item.id);
                showToast(item);
            });
            if (fresh.length) since = fresh[fresh.length - 1].created_at;
            if (matchesReservation(fresh, reservationId)) showReservationBanner();
        },
    });
}
