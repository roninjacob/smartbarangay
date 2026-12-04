import { Modal } from 'bootstrap';

// Opens the admin "Needs your attention" popup when the server rendered one (once per session).
// Bootstrap's modal provides the focus trap, Esc and the close buttons.
const popup = document.querySelector('[data-attention-popup]');
if (popup) {
    Modal.getOrCreateInstance(popup).show();
}
