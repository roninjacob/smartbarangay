// Styled confirmation for destructive or final actions (x-ui.confirm-dialog). A form opts in with
// data-confirm="Question"; data-confirm-detail, data-confirm-action and data-confirm-tone="primary" are optional.
// A hidden field with data-confirm-value gets that value only when the user confirms in the dialog.
// The same form is submitted to the same server route after confirming; nothing is sent when the user goes back.
// Without JavaScript (or without <dialog> support) the form submits as before, and the server rules still apply.
const dialog = document.querySelector('[data-confirm-dialog]');

if (dialog && typeof dialog.showModal === 'function') {
    const title = dialog.querySelector('[data-confirm-title]');
    const text = dialog.querySelector('[data-confirm-text]');
    const accept = dialog.querySelector('[data-confirm-accept]');
    let pending = null;
    let opener = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;
        if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
        // Stop here so no other submit handler (busy states, guards) runs before the answer.
        event.preventDefault();
        event.stopPropagation();
        pending = { form, submitter: event.submitter ?? null };
        opener = event.submitter ?? document.activeElement;
        title.textContent = form.dataset.confirm;
        text.textContent = form.dataset.confirmDetail || 'Please confirm this action.';
        accept.textContent = form.dataset.confirmAction || 'Confirm';
        const danger = form.dataset.confirmTone !== 'primary';
        dialog.classList.toggle('is-danger', danger);
        accept.classList.toggle('btn-danger', danger);
        accept.classList.toggle('btn-primary', !danger);
        dialog.showModal();
        dialog.querySelector('[data-confirm-cancel]').focus();
    }, true);

    dialog.addEventListener('close', () => {
        const chosen = dialog.returnValue === 'confirm';
        const request = pending;
        pending = null;
        dialog.returnValue = '';
        if (chosen && request) {
            // A confirmation the server requires (for example confirm_deactivate) is given here, in the dialog.
            request.form.querySelectorAll('[data-confirm-value]').forEach((field) => { field.value = field.dataset.confirmValue; });
            request.form.dataset.confirmed = '1';
            request.form.requestSubmit(request.submitter && request.form.contains(request.submitter) ? request.submitter : undefined);
        } else {
            opener?.focus?.();
        }
    });
}
