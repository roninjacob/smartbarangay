// Residency decision form: the quick buttons choose a decision, and the field list shows only for corrections.
// Without JavaScript the plain select and the whole list stay visible.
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
