const names = new Set(['first_name', 'middle_name', 'last_name', 'emergency_contact_name']);
const phones = new Set(['contact_number', 'emergency_contact_number']);
const plainText = new Set(['address_street', 'house_unit_number', 'address_zone_purok', 'occupation', 'civil_status', 'suffix']);

export function cleanText(value) {
    return value.trim().replace(/\s+/gu, ' ');
}

export function nameCase(value) {
    return cleanText(value).replace(/\p{L}[\p{L}\p{M}]*/gu, word => {
        const lower = word.toLowerCase();
        if (/^(?:de|da|del|dela|la|las|los|van|von|di|du|y)$/.test(word)) return word;
        if (/^(?:ii|iii|iv|vi|vii|viii|ix)$/i.test(word)) return word.toUpperCase();
        // Keep internal capitals such as McKay and DeLeon, and initials like AJ.
        if (word !== lower && word !== word.toUpperCase() && /^\p{Lu}/u.test(word)
            && !/\p{Ll}\p{Lu}\p{Ll}\p{Lu}/u.test(word)) return word;
        if (word.length <= 2 && word === word.toUpperCase()) return word;
        return lower.replace(/^\p{L}/u, first => first.toUpperCase());
    });
}

export function phoneValue(value) {
    const digits = value.replace(/[\s().-]/gu, '');
    const mobile = digits.match(/^(?:0|\+63)(9[0-9]{9})$/);
    return mobile ? '0' + mobile[1] : value.trim();
}

export function fieldProblem(field) {
    const value = field.value.trim();
    if (!value) return field.required && field.value ? 'Enter a value, not just spaces.' : '';
    if (names.has(field.name) && field.name !== 'emergency_contact_name' && !/^\p{L}[\p{L}\p{M} .’'-]*$/u.test(value)) {
        return 'Use letters, spaces, periods, apostrophes or hyphens.';
    }
    if (phones.has(field.name) && !/^(?:(?:0|\+63)(?:9\d{9}|[1-8]\d{8,9})|[1-9]\d{6,7})$/.test(value.replace(/[\s().-]/gu, ''))) {
        return 'Enter a Philippine mobile number like 0917 123 4567 or a valid landline.';
    }
    if (field.name === 'birthdate' && field.max && value > field.max) return 'Date of birth cannot be in the future.';
    return '';
}

export function setupResidentInputs(form) {
    // Only highlight the first browser error after an attempted registration.
    if (form.hasAttribute('data-registration')) {
        let reporting = false;
        form.addEventListener('invalid', event => {
            if (reporting) return;
            reporting = true;
            setTimeout(() => { reporting = false; }, 0);
            const field = event.target;
            if (field.classList.contains('is-invalid')) return;
            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
            const reset = () => {
                field.classList.remove('is-invalid');
                field.removeAttribute('aria-invalid');
                field.removeEventListener('input', reset);
                field.removeEventListener('change', reset);
            };
            field.addEventListener('input', reset);
            field.addEventListener('change', reset);
        }, true);
    }
    const street = form.elements.namedItem('address_street');
    const sitio = form.querySelector('[data-sitio-select]');
    if (street && sitio) {
        const hint = street.parentElement.querySelector('[data-street-duplicates-sitio]') ?? document.createElement('p');
        hint.className = 'form-text mb-0';
        hint.textContent = 'Your sitio is already part of your address. You can leave Street / landmark blank.';
        if (!hint.isConnected) street.after(hint);
        const key = text => text.trim().toLowerCase().replace(/^(sitio|sito|purok)\b/u, '').replace(/[^\p{L}\p{N}]/gu, '');
        const sync = () => {
            const selected = sitio.selectedOptions[0]?.textContent.replace(/ \(no longer offered\)$/, '') ?? '';
            hint.hidden = !sitio.value || !key(street.value) || key(street.value) !== key(selected);
        };
        street.addEventListener('input', sync);
        sitio.addEventListener('change', sync);
        sync();
    }

    for (const field of form.querySelectorAll('input:not([type="hidden"])')) {
        const name = field.name;
        const isName = names.has(name);
        if (!isName && !phones.has(name) && !plainText.has(name) && !['email', 'birthdate'].includes(name)
            && !(field.type === 'text' && name.startsWith('document_answers['))) continue;
        if (field.readOnly || field.disabled) continue;

        let keepCase = false;
        let undo;
        const validate = () => field.setCustomValidity(fieldProblem(field));
        field.addEventListener('input', () => {
            undo?.remove();
            validate();
        });
        field.addEventListener('change', () => {
            const original = cleanText(field.value);
            if (field.value === field.defaultValue) return;
            if (name === 'email') field.value = field.value.trim().toLowerCase();
            else if (phones.has(name)) field.value = phoneValue(field.value);
            else if (name !== 'birthdate') field.value = isName && !keepCase ? nameCase(original) : original;
            validate();
            if (!isName || original === field.value || !field.validity.valid) return;
            undo = document.createElement('button');
            undo.type = 'button';
            undo.className = 'btn btn-link btn-sm p-0';
            undo.textContent = 'Undo capitalization';
            undo.setAttribute('aria-label', 'Restore spelling: ' + original);
            undo.addEventListener('click', () => {
                keepCase = true;
                field.value = original;
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.focus();
            });
            const label = field.labels?.[0];
            if (label) {
                undo.classList.add('ms-2');
                label.after(undo);
            } else field.after(undo);
        });
    }
}
