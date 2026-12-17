import { askConfirm } from './confirm-dialog';

// Schedules page, Office hours: before saving, the server lists booked days that keep their old times and the app's dialog
// shows them. With nothing booked, with invalid values or without a connection the form is sent as usual; the server decides.
const form = document.querySelector('[data-office-impact]');

async function impactOf(values) {
    try {
        const response = await fetch(form.dataset.officeImpact, {
            method: 'POST', body: values, credentials: 'same-origin', redirect: 'manual', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (response.status !== 200) return null;
        const holder = document.createElement('template');
        holder.innerHTML = await response.text(); // our own Blade partial, escaped by the server

        return holder.content.querySelector('.oh-impact');
    } catch {
        return null;
    }
}

if (form) {
    let agreed = false;
    let checking = false;
    form.addEventListener('submit', async (event) => {
        if (agreed || event.defaultPrevented) return;
        event.preventDefault();
        if (checking) return;
        checking = true;
        const button = event.submitter;
        button?.setAttribute('aria-busy', 'true');
        const impact = await impactOf(new FormData(form));
        button?.removeAttribute('aria-busy');
        checking = false;
        agreed = impact === null || await askConfirm({
            title: impact.dataset.impactTitle, detail: impact.dataset.impactText, action: 'Save office hours', tone: 'primary', content: impact,
        });
        if (agreed) form.requestSubmit(button ?? undefined);
        else button?.focus();
    });
    // A changed answer, or a page that comes back, is checked again.
    ['input', 'change'].forEach((type) => form.addEventListener(type, () => { agreed = false; }));
    window.addEventListener('pageshow', () => { agreed = false; });
}
