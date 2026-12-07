// Prevent repeat submissions after native browser validation succeeds. The clicked button shows the busy label;
// a named button (for example "Save and continue", name="next") keeps its value through a hidden copy, because
// a disabled button is not sent with the form.
document.querySelectorAll('[data-service-submit]').forEach((form) => {
    if (form.hasAttribute('data-ready-modal')) return;
    const buttons = [...form.querySelectorAll('button[type="submit"]')];
    if (!buttons.length) return;
    const labels = new Map(buttons.map((button) => [button, button.innerHTML]));
    form.addEventListener('submit', (event) => {
        const button = event.submitter && buttons.includes(event.submitter) ? event.submitter : buttons[0];
        form.querySelector('[data-submitter-copy]')?.remove();
        if (button.name) {
            const copy = Object.assign(document.createElement('input'), { type: 'hidden', name: button.name, value: button.value });
            copy.dataset.submitterCopy = '';
            form.append(copy);
        }
        buttons.forEach((each) => { each.disabled = true; });
        button.textContent = button.dataset.savingLabel || 'Updating…';
        form.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', () => {
        buttons.forEach((button) => { button.disabled = false; button.innerHTML = labels.get(button); });
        form.querySelector('[data-submitter-copy]')?.remove();
        form.removeAttribute('aria-busy');
    });
});
