import { stepValue } from './stepper-helpers';

// − / + buttons beside a number input ([data-stepper]). The input stays a normal, typeable number field.
document.addEventListener('click', (event) => {
    const button = event.target.closest?.('[data-stepper-step]');
    if (!button) return;
    const input = button.closest('[data-stepper]')?.querySelector('input[type="number"]');
    if (!input || input.disabled) return;
    input.value = String(stepValue(input.value, Number(button.dataset.stepperStep), Number.parseInt(input.min, 10), Number.parseInt(input.max, 10)));
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
});
