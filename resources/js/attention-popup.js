import { Modal } from 'bootstrap';

// Binubuksan ang "Needs your attention" popup (admin, isang beses bawat session) o ang important updates
// (resident) kapag may ginawa ang server. Bootstrap modal ang bahala sa focus trap, Esc at close buttons.
const popup = document.querySelector('[data-attention-popup]');
if (popup) {
    const acknowledge = popup.querySelector('[data-acknowledge-notices]');
    if (acknowledge) {
        // Kapag isinara, acknowledged na lahat ng ipinakita; kapag binuksan ang isang update, aalis sa page
        // at iyon lang ang ia-acknowledge ng server, kaya lalabas ulit ang iba sa susunod na page.
        popup.addEventListener('hidden.bs.modal', () => {
            fetch(acknowledge.action, {
                method: 'POST', body: new FormData(acknowledge), headers: { Accept: 'application/json' }, credentials: 'same-origin', keepalive: true,
            }).catch(() => {});
        });
    }
    Modal.getOrCreateInstance(popup).show();
}
