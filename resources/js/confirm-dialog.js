// Styled confirmation for destructive or final actions (x-ui.confirm-dialog). A form opts in with
// data-confirm="Question"; data-confirm-detail, data-confirm-action and data-confirm-tone="primary" are optional.
// data-confirm-from="#select" takes the texts from the chosen option instead (for example one per residency decision).
// A hidden field with data-confirm-value gets that value only when the user confirms in the dialog.
// The same form is submitted to the same server route after confirming; nothing is sent when the user goes back.
// Without JavaScript (or without <dialog> support) the form submits as before, and the server rules still apply.
const dialog = document.querySelector('[data-confirm-dialog]');
let answer = null;

/**
 * Ask in the same dialog from script (unsaved changes, office hours impact). Resolves true or false; without the
 * dialog it falls back to the browser's own confirm box. "content" is an element shown under the text.
 */
export function askConfirm({ title: question, detail = '', action = 'Confirm', cancel = 'Go back', tone = 'danger', content = null } = {}) {
    if (!dialog || typeof dialog.showModal !== 'function' || dialog.open) {
        return Promise.resolve(window.confirm(detail ? `${question}\n\n${detail}` : question));
    }
    return new Promise((resolve) => {
        answer = resolve;
        show(question, detail, action, tone !== 'primary', cancel, content);
    });
}

function show(question, detail, action, danger, cancel = 'Go back', content = null) {
    dialog.querySelector('[data-confirm-title]').textContent = question;
    dialog.querySelector('[data-confirm-text]').textContent = detail || 'Please confirm this action.';
    dialog.querySelector('[data-confirm-extra]').replaceChildren(...(content ? [content] : []));
    dialog.classList.toggle('has-extra', content !== null);
    const accept = dialog.querySelector('[data-confirm-accept]');
    accept.textContent = action || 'Confirm';
    dialog.classList.toggle('is-danger', danger);
    accept.classList.toggle('btn-danger', danger);
    accept.classList.toggle('btn-primary', !danger);
    dialog.showModal();
    const back = dialog.querySelector('[data-confirm-cancel]');
    back.textContent = cancel;
    back.focus();
}

if (dialog && typeof dialog.showModal === 'function') {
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
        const option = form.dataset.confirmFrom ? form.querySelector(form.dataset.confirmFrom)?.selectedOptions[0] : null;
        const text = option?.dataset.confirm ? option.dataset : form.dataset;
        show(text.confirm, text.confirmDetail, text.confirmAction, text.confirmTone !== 'primary');
    }, true);

    dialog.addEventListener('close', () => {
        const chosen = dialog.returnValue === 'confirm';
        const request = pending;
        pending = null;
        dialog.returnValue = '';
        if (answer) {
            const resolve = answer;
            answer = null;
            resolve(chosen);
            return;
        }
        if (chosen && request) {
            // A confirmation the server requires (for example confirm_mark_missed) is given here, in the dialog.
            request.form.querySelectorAll('[data-confirm-value]').forEach((field) => { field.value = field.dataset.confirmValue; });
            request.form.dataset.confirmed = '1';
            request.form.requestSubmit(request.submitter && request.form.contains(request.submitter) ? request.submitter : undefined);
        } else {
            opener?.focus?.();
        }
    });
}
