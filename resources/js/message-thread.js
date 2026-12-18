import { leaveIfSignedOut } from './idle-timeout';
import { bodyState, dayLabel, isNearBottom, isSendShortcut, manilaDay, messagesToAdd, ownSiteLink, startsGroup } from './message-thread-helpers';
import { createPoller } from './notification-live-helpers';

// Bukas na conversation: nagtatanong ng bagong messages bawat 30 segundo habang kita ang page, laging kita
// ang pinakabagong message, at tumutulong sa text box. Text nodes lang ang gamit sa pagsulat ng message.
const card = document.querySelector('[data-message-thread]');

if (card) {
    const list = card.querySelector('[data-message-list]');
    const jump = card.querySelector('[data-message-jump]');
    let lastId = Number(card.dataset.lastId) || 0;

    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;

        return node;
    };

    const toNewest = (smooth = false) => {
        const calm = !smooth || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        list.scrollTo({ top: list.scrollHeight, behavior: calm ? 'auto' : 'smooth' });
        jump.hidden = true;
    };

    const add = (message) => {
        const previous = [...list.querySelectorAll('[data-message-id]')].pop()?.dataset;
        if (previous?.day !== message.day) {
            const day = element('li', 'msg-day');
            day.dataset.messageDay = message.day;
            day.append(element('span', '', dayLabel(message.day, manilaDay(new Date()))));
            list.append(day);
        }
        const head = startsGroup(previous, message);
        const item = element('li', `msg${message.mine ? ' is-mine' : ' is-new'}${head ? ' is-head' : ''}`);
        item.title = message.time;
        Object.assign(item.dataset, { messageId: message.id, author: message.author, group: head ? message.iso : previous.group, day: message.day });
        if (head) {
            const time = element('time', '', message.time);
            time.dateTime = message.iso;
            const meta = element('p', 'msg-meta');
            meta.append(element('b', '', message.author), ' ', time);
            item.append(meta);
        }
        const text = element('p', 'msg-body');
        message.parts.forEach((part) => {
            const href = part.href ? ownSiteLink(part.href, window.location.origin) : null;
            if (!href) {
                text.append(String(part.text));
                return;
            }
            const link = element('a', '', part.text);
            link.href = href;
            link.rel = 'noopener';
            text.append(link);
        });
        item.append(text);
        list.append(item);
    };

    toNewest();
    jump.addEventListener('click', () => { toNewest(true); list.focus({ preventScroll: true }); });
    list.addEventListener('scroll', () => { if (isNearBottom(list)) jump.hidden = true; }, { passive: true });

    const form = card.querySelector('[data-message-form]');
    if (form) {
        const body = form.querySelector('[data-message-body]');
        const send = form.querySelector('[data-message-send]');
        const count = form.querySelector('[data-message-count]');
        const update = () => {
            const state = bodyState(body.value, body.maxLength);
            count.textContent = state.label;
            count.classList.toggle('is-near', state.near);
            // Pinapanatiling disabled ng forms.js ang button habang sinesend ang message.
            if (form.dataset.busy !== '1') send.disabled = state.empty;
        };
        count.hidden = false;
        body.addEventListener('input', update);
        window.addEventListener('pageshow', update);
        body.addEventListener('keydown', (event) => {
            if (!isSendShortcut(event)) return;
            event.preventDefault();
            if (!send.disabled) form.requestSubmit(send);
        });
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
            // Page na bukas lampas hatinggabi: nagiging "Yesterday" ang "Today".
            const today = manilaDay(new Date());
            list.querySelectorAll('[data-message-day]').forEach((day) => { day.firstElementChild.textContent = dayLabel(day.dataset.messageDay, today); });
            const fresh = messagesToAdd(update?.messages, lastId);
            if (fresh.length) {
                const follow = list.hidden || isNearBottom(list);
                list.hidden = false;
                card.querySelector('[data-message-empty]').hidden = true;
                fresh.forEach(add);
                lastId = fresh[fresh.length - 1].id;
                // Hindi hinihila palayo ang nagbabasa ng lumang messages.
                if (follow) toNewest(true);
                else jump.hidden = false;
            }
            if (update?.open === false) {
                card.querySelector('[data-message-form]')?.remove();
                card.querySelector('[data-message-closed]').hidden = false;
            }
        },
    });
}
