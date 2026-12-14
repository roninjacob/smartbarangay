// Idle sign-out (08C): warns shortly before the server ends an inactive session, in every open tab. The server owns
// the rule (SignOutWhenIdle): this script asks it before warning and before leaving, so work in another tab or an
// active IoT scanner simply moves the deadline.
import { idlePlan, sharedDeadline, signInUrl, timeLeft } from './idle-timeout-helpers';

const dialog = document.querySelector('[data-idle-dialog]');
const STORAGE_KEY = 'sb-idle-deadline';
const RETRY_MS = 15000;
let ended = false;

function leave(idle) {
    if (ended) return;
    ended = true;
    // The session is over, so an "unsaved changes" question must not keep private data on the screen.
    window.addEventListener('beforeunload', (event) => event.stopImmediatePropagation(), { capture: true });
    window.location.assign(signInUrl(dialog?.dataset.idleLogin ?? '/login', window.location.origin, idle));
}

/** For background requests of a signed-in page: when the session is gone, go to the sign-in page. */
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

    const share = () => { try { window.localStorage.setItem(STORAGE_KEY, String(deadline)); } catch { /* storage is off: each tab asks the server itself */ } };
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

    // GET only asks; POST is the person's "Stay signed in". Returns false when the server could not be reached.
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
        // Entering the warning or the end: the server knows about other activity this page did not see.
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
    // Esc is a person answering: keep them signed in instead of only hiding the warning.
    dialog.addEventListener('cancel', (event) => { event.preventDefault(); extend(); });
    window.addEventListener('storage', (event) => {
        if (event.key !== STORAGE_KEY) return;
        deadline = sharedDeadline(deadline, event.newValue, Date.now(), timeoutMs);
        check();
    });
    // Timers sleep with the computer and in hidden tabs.
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    window.addEventListener('pageshow', async (event) => { if (event.persisted) { await ask('GET'); check(); } });

    share();
    schedule(idlePlan(Date.now(), deadline, warningMs).wait);
}
