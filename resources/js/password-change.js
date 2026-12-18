import { STRENGTH_LABELS, passwordChecks, passwordStrength } from './password-helpers';

// Live na rule list at strength hint sa Change password card. Walang sine-save o pinapadala kahit saan ang
// tinype.
document.querySelectorAll('[data-password-change]').forEach((form) => {
    const current = form.querySelector('[name="current_password"]');
    const password = form.querySelector('[name="password"]');
    const confirmation = form.querySelector('[name="password_confirmation"]');
    const strength = form.querySelector('[data-password-strength]');
    const label = form.querySelector('[data-password-strength-label]');
    if (!current || !password || !confirmation) return;

    const update = () => {
        const checks = passwordChecks(password.value, { current: current.value, confirmation: confirmation.value });
        Object.entries(checks).forEach(([rule, met]) => {
            form.querySelector(`[data-password-rule="${rule}"]`)?.classList.toggle('is-met', met);
        });
        const level = passwordStrength(password.value);
        if (strength) {
            strength.hidden = level === '';
            strength.dataset.level = level;
        }
        if (label) label.textContent = STRENGTH_LABELS[level] ?? '';
        confirmation.setCustomValidity(confirmation.value && !checks.match ? 'The new passwords do not match.' : '');
    };
    [current, password, confirmation].forEach((input) => input.addEventListener('input', update));
    update();
});
