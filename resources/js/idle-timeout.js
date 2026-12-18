// Idle sign-out: nagwa-warning bago tapusin ng server ang session na walang activity, sa bawat bukas na tab.
// Server ang may rule (SignOutWhenIdle): tinatanong muna ito bago mag-warning at bago umalis, kaya ang
// ginagawa sa ibang tab o active na IoT scanner ay nagpapahaba ng deadline.
import { idlePlan, sharedDeadline, signInUrl, timeLeft } from './idle-timeout-helpers';

const dialog = document.querySelector('[data-idle-dialog]');
const STORAGE_KEY = 'sb-idle-deadline';
const RETRY_MS = 15000;
let ended = false;

function leave(idle) {
    if (ended) return;
    ended = true;
    window.location.assign(signInUrl(dialog?.dataset.idleLogin ?? '/login', window.location.origin, idle));
}

/**
 * Para sa background requests ng naka-sign in na page: kapag wala na ang session, pupunta sa sign-in page.
 */
export function leaveIfSignedOut(response) {
    if (response.status !== 401 && response.status !== 419) return;
    response.clone().json().catch(() => null).then((body) => leave(body?.error === 'signed_out_idle'));
}

if (dialog && typeof dialog.showModal === 'function') {
    const timeoutMs = Number(dialog.dataset.idleSeconds) * 1000;
    const warningMs = Number(dialog.dataset.idleWarning) * 1000;
    const left = dialog.querySelector('[data-idle-left]');
    const error = dialog.querySelector('[data-idle-error]');
    const stay = dialog.querySelector('[data-idle-stay]');
    let deadline = Date.now() + timeoutMs;
    let timer;
    let asking = false;

    const share = () => { try { window.localStorage.setItem(STORAGE_KEY, String(deadline)); } catch { /* naka-off ang storage: bawat tab ay nagtatanong mismo sa server */ } };
    const schedule = (wait) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(check, Math.max(250, wait));
    };
    const close = () => { if (dialog.open) dialog.close(); };
    const warn = () => {
        left.textContent = timeLeft(deadline - Date.now());
        if (dialog.open) return;
        error.hidden = true;
        dialog.showModal();
        stay.focus();
    };

    // Nagtatanong lang ang GET; ang POST ay ang "Stay signed in" ng tao. False kapag hindi maabot ang server.
    async function ask(method) {
        try {
            const response = await fetch(dialog.dataset.idleUrl, {
                method, credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
            if (response.status === 401 || response.status === 419) {
                const body = await response.json().catch(() => null);
                leave(body?.error === 'signed_out_idle' || Date.now() >= deadline);

                return true;
            }
            if (!response.ok) return false;
            const body = await response.json();
            if (!Number.isFinite(body.seconds_left)) return false;
            deadline = Date.now() + body.seconds_left * 1000;
            share();

            return true;
        } catch {
            return false;
        }
    }

    async function check() {
        if (ended || asking) return;
        let plan = idlePlan(Date.now(), deadline, warningMs);
        // Papasok sa warning o sa dulo: alam ng server ang ibang activity na hindi nakita ng page na ito.
        if (plan.state === 'ended' || (plan.state === 'warn' && !dialog.open)) {
            asking = true;
            const answered = await ask('GET');
            asking = false;
            if (ended) return;
            plan = idlePlan(Date.now(), deadline, warningMs);
            if (plan.state === 'ended') {
                left.textContent = 'a moment';
                schedule(answered ? 1000 : RETRY_MS);

                return;
            }
        }
        if (plan.state === 'warn') warn(); else close();
        schedule(plan.wait);
    }

    async function extend() {
        if (ended || asking) return;
        asking = true;
        stay.disabled = true;
        const answered = await ask('POST');
        asking = false;
        stay.disabled = false;
        if (ended) return;
        error.hidden = answered;
        if (!answered) error.textContent = 'Could not reach SmartBarangay. Check your connection and try again.';
        check();
    }

    stay.addEventListener('click', extend);
    // Sagot ng tao ang Esc: panatilihin siyang naka-sign in imbes na itago lang ang warning.
    dialog.addEventListener('cancel', (event) => { event.preventDefault(); extend(); });
    window.addEventListener('storage', (event) => {
        if (event.key !== STORAGE_KEY) return;
        deadline = sharedDeadline(deadline, event.newValue, Date.now(), timeoutMs);
        check();
    });
    // Natutulog ang timers kasabay ng computer at sa nakatagong tabs.
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    window.addEventListener('pageshow', async (event) => { if (event.persisted) { await ask('GET'); check(); } });

    share();
    schedule(idlePlan(Date.now(), deadline, warningMs).wait);
}
