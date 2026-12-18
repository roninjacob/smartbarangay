// Settings > Sitios. Ang Add at Rename ay maliit na <dialog> modals; kapag walang JavaScript, ipinapakita ng
// links ang dialog sa page gamit ang #target (setup.css). Sina-salain ng search box ang naka-load na rows
// habang nagta-type; server search pa rin kapag Enter. Parehong routes at server rules sa bawat save.
const list = document.querySelector('[data-sitio-list]');

if (list) {
    const canModal = typeof HTMLDialogElement === 'function' && 'showModal' in HTMLDialogElement.prototype;

    function open(dialog, opener) {
        if (!canModal || !dialog) return false;
        dialog.returnFocus = opener ?? null;
        dialog.showModal();
        const input = dialog.querySelector('input:not([type="hidden"])');
        input?.focus();
        input?.select?.();
        return true;
    }

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-dialog-open]');
        if (opener && open(document.getElementById(opener.dataset.dialogOpen), opener)) {
            event.preventDefault();
            return;
        }
        const closer = event.target.closest('[data-dialog-close]');
        const dialog = closer?.closest('dialog');
        if (closer && dialog?.open) {
            event.preventDefault();
            dialog.close();
        }
    });

    document.querySelectorAll('dialog.st-dialog').forEach((dialog) => {
        dialog.addEventListener('close', () => dialog.returnFocus?.focus());
        // Kapag kinlik ang backdrop (labas ng form), sasara ito gaya ng Esc.
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    });

    open(document.querySelector('dialog[data-dialog-autoopen]'), list.querySelector('[data-dialog-open="sitio-add"]'));

    const filter = list.querySelector('[data-sitio-filter]');
    const rows = [...list.querySelectorAll('[data-sitio-row]')];
    const noMatch = list.querySelector('[data-sitio-no-match]');
    const status = list.querySelector('[data-sitio-filter-status]');
    const table = list.querySelector('.st-table')?.closest('.ui-table');

    filter?.addEventListener('input', () => {
        const query = filter.value.trim().toLowerCase();
        let shown = 0;
        rows.forEach((row) => {
            const match = query === '' || row.dataset.sitioName.includes(query);
            row.hidden = !match;
            if (match) shown += 1;
        });
        if (noMatch) noMatch.hidden = shown > 0 || rows.length === 0;
        if (table) table.hidden = shown === 0 && rows.length > 0;
        if (status) status.textContent = query === '' ? '' : `${shown} ${shown === 1 ? 'sitio' : 'sitios'} shown`;
    });
}
