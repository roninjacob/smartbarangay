import { askConfirm } from './confirm-dialog';

// Schedules page: bago i-save ang office hours o isara ang araw, sinasabi ng server kung aling bookings ang
// apektado at nililista ito ng dialog (nasa form[data-impact] ang address na tatanungin). Nagdedesisyon ulit
// ang server kapag sinend ang form. Kapag walang ililista, simpleng tanong muna kung may data-impact-confirm;
// kung wala, sinesend agad.

/** Listahang ico-confirm, 'invalid' kapag tinanggihan ng server ang values, o null kapag walang ililista. */
async function impactOf(form) {
    try {
        const response = await fetch(form.dataset.impact, {
            method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'manual', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (response.type === 'opaqueredirect') return 'invalid';
        if (response.status !== 200) return null;
        const holder = document.createElement('template');
        holder.innerHTML = await response.text(); // sariling Blade partial namin, naka-escape na sa server

        return holder.content.querySelector('[data-impact-title]');
    } catch {
        return null;
    }
}

/** True kapag puwede nang i-send ang form. */
function confirmed(form, impact) {
    if (impact === 'invalid') return true; // sinesend gaya ng dati, para makita sa page ang aayusin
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
    // Chine-check ulit kapag nagbago ang sagot o bumalik ang page.
    ['input', 'change'].forEach((type) => form.addEventListener(type, () => { agreed = false; }));
    window.addEventListener('pageshow', () => { agreed = false; });
});
