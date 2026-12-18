import { cycleStatusChip, prefersReducedMotion, readStatuses } from './motion';

// Dagdag lang sa UI; Laravel pa rin ang bahala sa validation at authentication.

// Pang-design na status chip sa brand panel ng account pages. Hindi gumagalaw kapag reduced motion.
const statusChip = document.querySelector('[data-auth-page] [data-au-status-cycle]');
if (statusChip && !prefersReducedMotion()) cycleStatusChip(statusChip, readStatuses(statusChip, 'auStatusCycle'));

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;

    button.hidden = false;
    const fieldLabel = document.querySelector(`label[for="${input.id}"]`)?.textContent.trim().toLowerCase() || 'password';

    button.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.textContent = visible ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', `${visible ? 'Hide' : 'Show'} ${fieldLabel}`);
    });
});

document.querySelectorAll('[data-auth-form]').forEach((form) => {
    const password = form.querySelector('[name="password"]');
    const confirmation = form.querySelector('[name="password_confirmation"]');
    const submit = form.querySelector('[type="submit"]');
    const originalLabel = submit?.innerHTML;

    if (password && confirmation) {
        const checkConfirmation = () => {
            confirmation.setCustomValidity(
                confirmation.value && confirmation.value !== password.value
                    ? 'The passwords do not match.'
                    : ''
            );
        };
        password.addEventListener('input', checkConfirmation);
        confirmation.addEventListener('input', checkConfirmation);
    }

    form.addEventListener('submit', () => {
        if (!submit) return;
        submit.disabled = true;
        submit.textContent = submit.dataset.submitLabel;
        form.setAttribute('aria-busy', 'true');
    });

    // Ibinabalik ang form kapag bumalik gamit ang Back button.
    window.addEventListener('pageshow', () => {
        if (!submit) return;
        submit.disabled = false;
        submit.innerHTML = originalLabel;
        form.removeAttribute('aria-busy');
    });
});
