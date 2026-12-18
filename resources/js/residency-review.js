// Form ng residency decision: pinipili ng quick buttons ang decision, at lumalabas lang ang field list kapag
// pagpapaayos. Kapag walang JavaScript, kita ang plain select at buong listahan.
const form = document.querySelector('[data-residency-form]');

if (form) {
    const select = form.querySelector('#residency_status');
    const fields = form.querySelector('[data-residency-fields]');
    const message = form.querySelector('#resident_message');
    const quick = form.querySelector('[data-residency-quick]');
    const sync = () => {
        fields.hidden = select.value !== 'needs_correction';
        message.required = ['needs_correction', 'rejected'].includes(select.value);
        quick.querySelectorAll('[data-decision]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.decision === select.value)));
    };
    quick.hidden = false;
    quick.addEventListener('click', (event) => {
        const button = event.target.closest('[data-decision]');
        if (!button) return;
        select.value = button.dataset.decision;
        sync();
        if (message.required) message.focus();
    });
    select.addEventListener('change', sync);
    sync();
}
