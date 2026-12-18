// Magandang confirmation para sa delete o final na actions (x-ui.confirm-dialog). Mag-opt in ang form gamit
// ang data-confirm="Question"; optional ang data-confirm-detail, data-confirm-action at
// data-confirm-tone="primary". Kinukuha ng data-confirm-from="#select" ang text sa napiling option (halimbawa
// isa bawat residency decision). Ang hidden field na may data-confirm-value ay nalalagyan lang ng value kapag
// nag-confirm sa dialog. Pareho pa ring form at route ang sinu-submit pagkatapos mag-confirm; walang
// pinapadala kapag bumalik. Kapag walang JavaScript (o walang <dialog>), normal na nagsu-submit ang form at
// server rules pa rin ang sinusunod.
const dialog = document.querySelector('[data-confirm-dialog]');
let answer = null;

/**
 * Pagtatanong sa parehong dialog galing sa script (unsaved changes, office hours impact). Ibinabalik ang true
 * o false; kapag walang dialog, gamit ang confirm box ng browser. Ang "content" ay element na ipinapakita sa
 * ilalim ng text.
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
        // Tumigil dito para walang ibang submit handler (busy states, guards) na tumakbo bago sumagot.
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
            // Dito ibinibigay sa dialog ang confirmation na kailangan ng server (halimbawa
            // confirm_mark_missed).
            request.form.querySelectorAll('[data-confirm-value]').forEach((field) => { field.value = field.dataset.confirmValue; });
            request.form.dataset.confirmed = '1';
            request.form.requestSubmit(request.submitter && request.form.contains(request.submitter) ? request.submitter : undefined);
        } else {
            opener?.focus?.();
        }
    });
}
