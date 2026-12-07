// Document field form (Service setup, step 3): shows only the settings for the chosen kind of answer, fills the
// short name and type when a detail from the resident's account is chosen, and keeps a live preview of the
// input residents will see. Without JavaScript every setting stays visible and the server rules still apply.
const SAMPLES = { text: 'Employment', number: '5', date: '2026-11-12' };

document.querySelectorAll('[data-builder-field]').forEach((form) => {
    const checked = (name) => form.querySelector(`input[name="${name}"]:checked`)?.value;
    const typeInputs = [...form.querySelectorAll('input[name="field_type"]')];
    const system = form.querySelector('[data-builder-system]');
    const label = form.querySelector('[data-builder-label]');
    const name = form.querySelector('[data-builder-name]');
    const options = form.querySelector('[data-builder-options]');
    const preview = document.querySelector('[data-builder-preview]');

    const refresh = () => {
        const type = checked('field_type');
        const source = checked('source');
        form.querySelectorAll('[data-builder-for]').forEach((group) => {
            const visible = group.dataset.builderFor === type;
            group.hidden = !visible;
            group.querySelectorAll('input, textarea').forEach((input) => {
                input.disabled = !visible;
                input.required = visible && group.dataset.builderFor === 'dropdown';
            });
        });
        form.querySelectorAll('[data-builder-when]').forEach((group) => { group.hidden = group.dataset.builderWhen !== source; });
        if (!preview) return;
        preview.querySelector('[data-preview-label]').textContent = label.value.trim() || 'Your question';
        preview.querySelector('[data-preview-optional]').textContent = checked('is_required') === '1' ? '' : '(optional)';
        const choices = (options?.value ?? '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
        const input = preview.querySelector('[data-preview-input]');
        input.textContent = type === 'dropdown' ? (choices[0] ?? 'Choose…') : SAMPLES[type] ?? '';
        input.dataset.kind = type ?? 'text';
        preview.querySelector('[data-preview-system]').hidden = source !== 'system';
        preview.classList.toggle('is-system', source === 'system');
    };

    system?.addEventListener('change', () => {
        const option = system.selectedOptions[0];
        if (!option?.value) return;
        name.value = option.value;
        if (!label.value.trim()) label.value = option.dataset.label;
        const match = typeInputs.find((input) => input.value === option.dataset.type);
        if (match) match.checked = true;
        refresh();
    });
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
});
