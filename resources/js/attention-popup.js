import { Modal } from 'bootstrap';

// Opens the "Needs your attention" popup (admin, once per session) or the important updates (resident) when the
// server rendered one. Bootstrap's modal provides the focus trap, Esc and the close buttons.
const popup = document.querySelector('[data-attention-popup]');
if (popup) {
    const acknowledge = popup.querySelector('[data-acknowledge-notices]');
    if (acknowledge) {
        // Closing acknowledges everything that was shown; opening one update leaves the page and the server
        // acknowledges that one, so the others show again on the next page.
        popup.addEventListener('hidden.bs.modal', () => {
            fetch(acknowledge.action, {
                method: 'POST', body: new FormData(acknowledge), headers: { Accept: 'application/json' }, credentials: 'same-origin', keepalive: true,
            }).catch(() => {});
        });
    }
    Modal.getOrCreateInstance(popup).show();
}
