import { askConfirm } from './confirm-dialog';

// Schedules page: bago i-save ang office hours o isara ang araw, sinasabi ng server kung aling bookings ang
// apektado at nililista ito ng dialog (nasa form[data-impact] ang address na tatanungin). Nagdedesisyon ulit
// ang server kapag sinend ang form. Kapag walang ililista, simpleng tanong muna kung may data-impact-confirm;
// kung wala, sinesend agad.

/** Only 204 means no impact. Never proceed on a failed preview. */
async function impactOf(form) {
    try {
        const response = await fetch(form.dataset.impact, {
            method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'manual', signal: globalThis.AbortSignal?.timeout?.(15000),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (response.status === 204) return null;
        if (response.status === 422) {
            const { errors } = await response.json();
            return { invalid: true, message: Object.values(errors).flat().join(' ') };
        }
        if (response.status !== 200) return 'failed';
        const holder = document.createElement('template');
        holder.innerHTML = await response.text(); // sariling Blade partial namin, naka-escape na sa server

        return holder.content.querySelector('[data-impact-title]') ?? 'failed';
    } catch {
        return 'failed';
    }
}

/** True kapag puwede nang i-send ang form. */
function confirmed(form, impact) {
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
        form.querySelector('[name="impact_revision"]')?.remove();
        form.querySelector('[data-impact-error]')?.remove();
        const values = () => JSON.stringify([...new FormData(form)]);
        const before = values();
        const impact = await impactOf(form);
        button?.removeAttribute('aria-busy');
        const failed = impact === 'failed' || impact?.invalid;
        const ok = !failed && await confirmed(form, impact);
        checking = false;
        if (failed || values() !== before) {
            const error = document.createElement('p');
            error.dataset.impactError = '';
            error.className = 'alert alert-warning';
            error.setAttribute('role', 'alert');
            error.textContent = impact?.message || 'Could not confirm the affected appointments. Check your changes and try again.';
            form.prepend(error);
            return;
        }
        agreed = ok;
        if (agreed && impact?.dataset?.impactRevision) {
            form.append(Object.assign(document.createElement('input'), {
                type: 'hidden', name: 'impact_revision', value: impact.dataset.impactRevision,
            }));
        }
        if (agreed) {
            try { form.requestSubmit(button ?? undefined); } finally { agreed = false; }
        } else button?.focus();
    });
});
