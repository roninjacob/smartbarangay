import { askConfirm } from './confirm-dialog';

// Schedules page: before office hours are saved or a day is closed, the server says which bookings are affected and the
// app's dialog lists them (form[data-impact] holds the address to ask). The server decides again when the form is sent.
// With nothing to list, data-impact-confirm asks a simple question first; without it the form is sent right away.

/** The list to confirm, 'invalid' when the server refused the values, or null when there is nothing to list. */
async function impactOf(form) {
    try {
        const response = await fetch(form.dataset.impact, {
            method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'manual', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (response.type === 'opaqueredirect') return 'invalid';
        if (response.status !== 200) return null;
        const holder = document.createElement('template');
        holder.innerHTML = await response.text(); // our own Blade partial, escaped by the server

        return holder.content.querySelector('[data-impact-title]');
    } catch {
        return null;
    }
}

/** True when the form may be sent. */
function confirmed(form, impact) {
    if (impact === 'invalid') return true; // sent as usual, so the page shows what to correct
    if (impact !== null) {
        const { impactTitle, impactText, impactAction, impactTone } = impact.dataset;

        return askConfirm({ title: impactTitle, detail: impactText, action: impactAction, tone: impactTone, content: impact });
    }
    const { impactConfirm, impactDetail, impactAction } = form.dataset;

    return impactConfirm ? askConfirm({ title: impactConfirm, detail: impactDetail, action: impactAction }) : true;
}

document.querySelectorAll('form[data-impact]').forEach((form) => {
    let agreed = false;
    let checking = false;
    form.addEventListener('submit', async (event) => {
        if (agreed || event.defaultPrevented) return;
        event.preventDefault();
        if (checking) return;
        checking = true;
        const button = event.submitter;
        button?.setAttribute('aria-busy', 'true');
        const impact = await impactOf(form);
        button?.removeAttribute('aria-busy');
        agreed = await confirmed(form, impact);
        checking = false;
        if (agreed) form.requestSubmit(button ?? undefined);
        else button?.focus();
    });
    // A changed answer, or a page that comes back, is checked again.
    ['input', 'change'].forEach((type) => form.addEventListener(type, () => { agreed = false; }));
    window.addEventListener('pageshow', () => { agreed = false; });
});
