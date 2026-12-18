// Top-bar search ni admin: live na suggestions na naka-group sa ARIA combobox. Kapag 2+ characters,
// naghihintay ng 250 ms, kina-cancel ang naunang request at nagtatanong sa /admin/search/suggest. textContent
// ang gamit sa lahat ng galing sa server (hindi innerHTML), kaya hindi makakapag-inject ng markup ang names
// at services. Ctrl+K o "/" para sa focus; Up/Down para gumalaw, Enter para buksan, Esc para isara. Sa phone,
// full-width sheet ang binubuksan ng search icon.
import { leaveIfSignedOut } from './idle-timeout';
import { openPage } from './unsaved-guard';
import {
    clearRecent, countLabel, createDebouncer, createRequestGate, flattenGroups, highlightParts, isSearchShortcut,
    nextIndex, normalizeTerm, readRecent, saveRecent, shouldSuggest,
} from './global-search-helpers';

const root = document.querySelector('[data-global-search]');

function storage() {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

if (root) {
    const form = root.querySelector('form');
    const input = root.querySelector('[role="combobox"]');
    const popover = root.querySelector('[data-gs-popover]');
    const listbox = root.querySelector('[data-gs-listbox]');
    const footer = root.querySelector('[data-gs-footer]');
    const message = root.querySelector('[data-gs-message]');
    const status = root.querySelector('[data-gs-status]');
    const spinner = root.querySelector('[data-gs-spinner]');
    const opener = document.querySelector('[data-gs-open]');
    const quickLinks = [...root.querySelectorAll('[data-gs-quick] a')].map((link) => ({ title: link.textContent.trim(), url: link.href, meta: link.dataset.hint, icon: link.dataset.icon }));
    const icon = (name) => root.querySelector(`template[data-gs-icon="${name}"]`)?.content.firstElementChild?.cloneNode(true) ?? null;
    const gate = createRequestGate();
    let options = [];
    let active = -1;

    const setActive = (index) => {
        options.forEach((option, position) => option.element.setAttribute('aria-selected', String(position === index)));
        active = index;
        const current = options[index];
        if (current) {
            input.setAttribute('aria-activedescendant', current.element.id);
            current.element.scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    };

    const open = () => {
        popover.hidden = false;
        root.classList.add('has-popover');
        input.setAttribute('aria-expanded', 'true');
    };

    const close = () => {
        popover.hidden = true;
        root.classList.remove('has-popover');
        input.setAttribute('aria-expanded', 'false');
        setActive(-1);
    };

    const closeSheet = () => {
        close();
        root.classList.remove('is-open');
        opener?.setAttribute('aria-expanded', 'false');
    };

    const setLoading = (loading) => {
        spinner.hidden = !loading;
        root.classList.toggle('is-loading', loading);
    };

    const option = (item, term, index, iconName) => {
        const element = document.createElement('a');
        element.id = `gs-option-${index}`;
        element.className = 'gs-option';
        element.href = item.url;
        element.setAttribute('role', 'option');
        element.setAttribute('aria-selected', 'false');
        element.tabIndex = -1;
        const mark = document.createElement('span');
        mark.className = 'gs-option-icon';
        mark.setAttribute('aria-hidden', 'true');
        const svg = icon(item.icon) ?? icon(iconName);
        if (svg) mark.append(svg);
        const text = document.createElement('span');
        text.className = 'gs-option-text';
        for (const [className, value] of [['gs-option-title', item.title], ['gs-option-meta', item.meta]]) {
            if (!value) continue;
            const line = document.createElement('span');
            line.className = className;
            for (const part of highlightParts(value, term)) {
                const piece = document.createElement(part.match ? 'mark' : 'span');
                piece.textContent = part.text;
                line.append(piece);
            }
            text.append(line);
        }
        element.append(mark, text);
        if (item.badge?.label) {
            const badge = document.createElement('span');
            badge.className = `ui-badge gs-option-badge ${String(item.badge.tone ?? '').replace(/[^a-z0-9_ -]/gi, '')}`;
            badge.textContent = item.badge.label;
            element.append(badge);
        }
        element.addEventListener('mousedown', (event) => event.preventDefault());
        element.addEventListener('click', () => saveRecent(storage(), input.value));
        return element;
    };

    const section = (label, iconName) => {
        const group = document.createElement('div');
        group.className = 'gs-group';
        group.setAttribute('role', 'group');
        const heading = document.createElement('div');
        heading.className = 'gs-group-label';
        heading.id = `gs-group-${label.toLowerCase().replace(/[^a-z]+/g, '-')}`;
        const svg = icon(iconName);
        if (svg) heading.append(svg);
        heading.append(document.createTextNode(label));
        group.setAttribute('aria-labelledby', heading.id);
        group.append(heading);
        return group;
    };

    const render = (groups, term, emptyMessage = null) => {
        listbox.replaceChildren();
        options = [];
        let index = 0;
        for (const group of groups) {
            if (!group.items.length) continue;
            const element = section(group.label, group.icon);
            element.dataset.group = group.key;
            for (const item of group.items) {
                const node = option(item, term, index++, group.itemIcon ?? group.icon);
                element.append(node);
                options.push({ element: node, item });
            }
            listbox.append(element);
        }
        message.replaceChildren();
        message.hidden = !emptyMessage;
        if (emptyMessage) {
            const title = document.createElement('b');
            title.textContent = emptyMessage.title;
            const tip = document.createElement('span');
            tip.textContent = emptyMessage.tip;
            message.append(title, tip);
            if (emptyMessage.retry) {
                // Puwedeng subukan ulit ang bigong search nang hindi nagta-type ulit.
                const retry = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-sm btn-outline-primary gs-retry', textContent: 'Try again' });
                retry.addEventListener('click', () => { input.focus(); emptyMessage.retry(); });
                message.append(retry);
            }
        }
        listbox.hidden = options.length === 0;
        setActive(-1);
        open();
    };

    const renderFooter = (url, term) => {
        footer.replaceChildren();
        if (!url) return;
        const link = document.createElement('a');
        link.href = url;
        link.className = 'gs-see-all';
        link.textContent = `See all results for “${term}”`;
        link.addEventListener('mousedown', (event) => event.preventDefault());
        link.addEventListener('click', () => saveRecent(storage(), term));
        footer.append(link);
    };

    const showStart = () => {
        const recent = readRecent(storage());
        const groups = [];
        if (recent.length) {
            groups.push({ key: 'recent', label: 'Recent searches', icon: 'history', items: recent.map((term) => ({ title: term, meta: '', url: `${form.action}?q=${encodeURIComponent(term)}` })) });
        }
        groups.push({ key: 'quick', label: 'Quick links', icon: 'arrow', items: quickLinks });
        render(groups, '');
        footer.replaceChildren();
        if (recent.length) {
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'gs-clear';
            clear.textContent = 'Clear recent searches';
            clear.addEventListener('mousedown', (event) => event.preventDefault());
            clear.addEventListener('click', () => { clearRecent(storage()); showStart(); });
            footer.append(clear);
        }
        status.textContent = '';
    };

    const suggest = async (term) => {
        const request = gate.begin();
        setLoading(true);
        try {
            const url = new URL(root.dataset.suggestUrl, window.location.origin);
            url.searchParams.set('q', term);
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: request.signal, credentials: 'same-origin' });
            if (!request.isCurrent()) return;
            leaveIfSignedOut(response);
            if (!response.ok) throw new Error(response.status === 429 ? 'Too many searches. Wait a moment.' : 'Search is unavailable right now.');
            const data = await response.json();
            if (!request.isCurrent() || normalizeTerm(input.value) !== term) return;
            const groups = (data.groups ?? []).map((group) => ({ ...group, itemIcon: group.key === 'pages' ? 'arrow' : group.icon,
                items: flattenGroups([group]) }));
            const total = groups.reduce((sum, group) => sum + group.items.length, 0);
            render(groups, term, total === 0 ? { title: 'No matches', tip: 'Try part of a name, a request number like #12, or a page such as “reports”.' } : null);
            renderFooter(data.see_all_url, term);
            status.textContent = countLabel(total);
        } catch (error) {
            if (error?.name === 'AbortError' || !request.isCurrent()) return;
            render([], term, { title: 'Search did not load', tip: error?.message ?? 'Check your connection.', retry: () => suggest(term) });
            footer.replaceChildren();
            status.textContent = 'Search did not load';
        } finally {
            if (request.isCurrent()) setLoading(false);
        }
    };

    const debounced = createDebouncer((term) => suggest(term));

    const update = () => {
        const term = normalizeTerm(input.value);
        if (!shouldSuggest(term)) {
            debounced.cancel();
            gate.abort();
            setLoading(false);
            if (term === '') showStart();
            else { render([], term, { title: 'Keep typing', tip: 'Type at least 2 characters.' }); footer.replaceChildren(); }
            return;
        }
        debounced.call(term);
    };

    input.addEventListener('input', update);
    input.addEventListener('focus', update);
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (popover.hidden) update();
            setActive(nextIndex(active, options.length, event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Enter' && options[active]) {
            event.preventDefault();
            saveRecent(storage(), input.value);
            openPage(options[active].item.url);
        } else if (event.key === 'Escape') {
            if (!popover.hidden) { event.preventDefault(); close(); } else if (root.classList.contains('is-open')) closeSheet();
        }
    });
    form.addEventListener('submit', (event) => {
        if (!shouldSuggest(input.value)) { event.preventDefault(); return; }
        saveRecent(storage(), input.value);
    });
    input.addEventListener('blur', () => window.setTimeout(() => { if (!root.contains(document.activeElement)) close(); }, 120));
    document.addEventListener('pointerdown', (event) => { if (!root.contains(event.target) && event.target !== opener && !opener?.contains(event.target)) close(); });

    opener?.addEventListener('click', () => {
        const opening = !root.classList.contains('is-open');
        root.classList.toggle('is-open', opening);
        opener.setAttribute('aria-expanded', String(opening));
        if (opening) input.focus();
        else closeSheet();
    });
    root.querySelector('[data-gs-close]')?.addEventListener('click', () => { closeSheet(); opener?.focus(); });

    document.addEventListener('keydown', (event) => {
        if (!isSearchShortcut(event)) return;
        event.preventDefault();
        if (opener && window.getComputedStyle(opener).display !== 'none') {
            root.classList.add('is-open');
            opener.setAttribute('aria-expanded', 'true');
        }
        input.focus();
        input.select();
    });
}
