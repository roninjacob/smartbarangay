// Display typed values separately from the saved checklist. Never write to the form.
const preview = document.querySelector('[data-service-preview]');
if (preview) {
    const form = preview.closest('form');
    const name = form.querySelector('#service-name');
    const description = form.querySelector('#service-description');
    const fee = form.querySelector('#service-fee');
    const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const refresh = () => {
        preview.querySelector('[data-preview-name]').textContent = name.value.trim() || 'Service name';
        preview.querySelector('[data-preview-description]').textContent = description.value.trim();
        preview.querySelector('[data-preview-fee]').textContent = !fee.validity.valid
            ? 'Enter a valid fee'
            : fee.valueAsNumber === 0 ? 'Free' : peso.format(fee.valueAsNumber);
        preview.hidden = false;
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
    refresh();
}
