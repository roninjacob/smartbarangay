import { leaveIfSignedOut } from './idle-timeout';
import { messagesToAdd, ownSiteLink, remainingText } from './message-thread-helpers';
import { createPoller } from './notification-live-helpers';

// An open conversation: asks for newer messages every 30 seconds while the page is visible, and counts characters.
// Message text is only ever written as text nodes.
const card = document.querySelector('[data-message-thread]');

if (card) {
    const list = card.querySelector('[data-message-list]');
    const body = card.querySelector('[data-message-body]');
    const count = card.querySelector('[data-message-count]');
    let lastId = Number(card.dataset.lastId) || 0;

    const row = (message) => {
        const item = document.createElement('li');
        item.className = `msg${message.mine ? ' is-mine' : ' is-new'}`;
        const meta = document.createElement('p');
        meta.className = 'msg-meta';
        const author = document.createElement('b');
        author.textContent = message.author;
        const time = document.createElement('time');
        time.dateTime = message.iso;
        time.textContent = message.time;
        meta.append(author, ' ', time);
        const text = document.createElement('p');
        text.className = 'msg-body';
        message.parts.forEach((part) => {
            const href = part.href ? ownSiteLink(part.href, window.location.origin) : null;
            if (!href) {
                text.append(String(part.text));
                return;
            }
            const link = document.createElement('a');
            link.href = href;
            link.rel = 'noopener';
            link.textContent = part.text;
            text.append(link);
        });
        item.append(meta, text);

        return item;
    };

    list.scrollTop = list.scrollHeight;
    if (body && count) {
        const update = () => { count.textContent = remainingText(body.value.length, body.maxLength); };
        body.addEventListener('input', update);
        update();
    }

    createPoller({
        doc: document,
        async fetchSummary() {
            const response = await fetch(`${card.dataset.messageThread}?after=${lastId}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            leaveIfSignedOut(response);
            if (!response.ok) throw new Error(`Message update failed (${response.status})`);

            return response.json();
        },
        onSummary(update) {
            messagesToAdd(update?.messages, lastId).forEach((message) => {
                list.hidden = false;
                card.querySelector('[data-message-empty]').hidden = true;
                list.append(row(message));
                lastId = message.id;
                list.scrollTop = list.scrollHeight;
            });
            if (update?.open === false) {
                card.querySelector('[data-message-form]')?.remove();
                card.querySelector('[data-message-closed]').hidden = false;
            }
        },
    });
}
