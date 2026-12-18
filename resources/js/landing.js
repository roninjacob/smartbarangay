import { boatCourse, headerIsCondensed, nextCycleIndex, readyMessage, tabIndexAfterKey } from './landing-helpers';
import { countUp, cycleStatusChip, prefersReducedMotion, readStatuses } from './motion';

// Presentation-only behaviour for the public landing page. Content is fully visible without JS;
// under prefers-reduced-motion nothing animates and values are shown as rendered by the server.
const root = document.querySelector('[data-landing]');

// A list of links becomes tabs: one panel at a time, arrow keys between them. --step moves the boat or the line.
function startTabs(box, animate) {
    const tabs = [...box.querySelectorAll('[data-lp-tab]')];
    const panels = [...box.querySelectorAll('[data-lp-panel]')];
    let current = 0;
    const show = (index, entering = true) => {
        if (index !== current) box.style.setProperty('--way', index < current ? -1 : 1);
        current = index;
        box.style.setProperty('--step', index + 1);
        tabs.forEach((tab, i) => {
            tab.setAttribute('aria-selected', String(i === index));
            tab.tabIndex = i === index ? 0 : -1;
            tab.parentElement.classList.toggle('is-current', i === index);
            tab.parentElement.classList.toggle('is-done', i < index);
        });
        panels.forEach((panel, i) => {
            panel.hidden = i !== index;
            panel.classList.toggle('is-entering', entering && i === index);
        });
    };
    box.querySelector('[data-lp-tablist]').setAttribute('role', 'tablist');
    tabs.forEach((tab, index) => {
        tab.parentElement.setAttribute('role', 'presentation');
        tab.setAttribute('role', 'tab');
        tab.id = `${panels[index].id}-tab`;
        tab.setAttribute('aria-controls', panels[index].id);
        panels[index].setAttribute('role', 'tabpanel');
        panels[index].setAttribute('aria-labelledby', tab.id);
        tab.addEventListener('click', (event) => { event.preventDefault(); show(index); });
        tab.addEventListener('keydown', (event) => {
            const target = tabIndexAfterKey(event.key, index, tabs.length);
            if (target === null) return;
            event.preventDefault();
            show(target);
            tabs[target].focus();
        });
    });
    show(0, false);

    // The statuses play by themselves while they are on screen, until the visitor takes over.
    if (!animate || !box.hasAttribute('data-lp-autoplay')) return;
    let visible = false;
    const timer = window.setInterval(() => { if (visible && !document.hidden) show(nextCycleIndex(current, tabs.length)); }, 3800);
    ['pointerenter', 'pointerdown', 'focusin'].forEach((name) => box.addEventListener(name, () => window.clearInterval(timer), { once: true }));
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; }, { threshold: 0.5 }).observe(box);
}

// The boat of the hero goes where the mouse is or where the bay is tapped, and sails by itself when nobody steers.
function startBoat(bay) {
    const boat = bay.querySelector('[data-lp-boat]');
    let at = 16;
    let steeredAt = 0;
    const sail = (percent) => {
        // On a phone the barangay hall takes the right half of the bay.
        const course = boatCourse(at, percent, 12, window.innerWidth < 768 ? 28 : 62);
        if (!course) return;
        at = course.to;
        boat.style.setProperty('--boat', `${at}%`);
        boat.style.setProperty('--way', course.way);
    };
    const steer = (event) => {
        if (event.timeStamp - steeredAt < 350) return;
        steeredAt = event.timeStamp;
        sail(event.clientX / window.innerWidth * 100);
    };
    bay.addEventListener('pointermove', (event) => { if (event.pointerType === 'mouse') steer(event); }, { passive: true });
    bay.addEventListener('pointerdown', steer, { passive: true });
    const course = [58, 22, 44, 12];
    let next = 0;
    const drift = () => {
        if (document.hidden || performance.now() - steeredAt < 6000) return;
        sail(course[next]);
        next = nextCycleIndex(next, course.length);
    };
    window.setTimeout(drift, 900);
    window.setInterval(drift, 6500);
}

function startChecklist(list, ready) {
    const boxes = [...list.querySelectorAll('input')];
    const count = ready.querySelector('[data-lp-ready-count]');
    const text = ready.querySelector('[data-lp-ready-text]');
    const update = () => {
        const done = boxes.filter((box) => box.checked).length;
        ready.style.setProperty('--ready', done / boxes.length * 100);
        ready.classList.toggle('is-done', done === boxes.length);
        count.textContent = `${done} of ${boxes.length} ready`;
        text.textContent = text.dataset[readyMessage(done, boxes.length)];
    };
    list.addEventListener('change', update);
    update();
}

// The QR demo: the ticket is scanned, checked, then verified. It plays once on arrival and again with the button.
function startScan(scan, steps, button) {
    let timers = [];
    const play = () => {
        timers.forEach(window.clearTimeout);
        scan.classList.remove('is-playing', 'is-idle');
        void scan.offsetWidth;
        scan.classList.add('is-playing');
        timers = [0, 1100, 2100].map((delay, step) => window.setTimeout(() => {
            steps.forEach((item, i) => item.classList.toggle('is-on', i === step));
        }, delay));
    };
    scan.classList.add('is-idle');
    button.hidden = false;
    button.addEventListener('click', play);
    const arrival = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        arrival.disconnect();
        play();
    }, { threshold: 0.6 });
    arrival.observe(scan);
}

function startTopics(topics, items) {
    topics.hidden = false;
    topics.addEventListener('click', ({ target }) => {
        const chosen = target.closest('button');
        if (!chosen) return;
        topics.querySelectorAll('button').forEach((button) => button.setAttribute('aria-pressed', String(button === chosen)));
        items.forEach((item) => { item.hidden = chosen.dataset.topic !== '' && item.dataset.topic !== chosen.dataset.topic; });
    });
}

function startHeader() {
    const header = root.querySelector('[data-lp-header]');
    const toggle = header.querySelector('[aria-controls="public-nav"]');
    const menu = root.querySelector('#public-nav');
    const items = [...menu.querySelectorAll('[data-lp-nav]')].map((link) => ({
        link, section: document.getElementById(link.dataset.lpNav),
    }));
    let current;
    let frame;
    const update = () => {
        frame = null;
        const marker = Math.max(112, window.innerHeight * 0.32);
        const active = items.find(({ section }) => {
            const { top, bottom } = section.getBoundingClientRect();
            return top <= marker && bottom > marker;
        });
        header.classList.toggle('is-condensed', headerIsCondensed(window.scrollY));
        if (active === current) return;
        current?.link.removeAttribute('aria-current');
        current = active;
        current?.link.setAttribute('aria-current', 'location');
    };
    const schedule = () => { frame ??= requestAnimationFrame(update); };
    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    if ('ResizeObserver' in window) new ResizeObserver(schedule).observe(root);
    update();

    const closeMenu = () => {
        if (menu.classList.contains('show')) toggle.click();
    };
    menu.addEventListener('click', (event) => {
        if (event.target.closest('[data-lp-nav]')) closeMenu();
    });
    document.addEventListener('click', (event) => {
        if (!header.contains(event.target)) closeMenu();
    });
    header.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !menu.classList.contains('show')) return;
        closeMenu();
        toggle.focus();
    });
}

if (root) {
    const canObserve = 'IntersectionObserver' in window;
    const animate = canObserve && !prefersReducedMotion();
    if (animate) root.classList.add('lp-motion');
    startHeader();

    // Tapping the sun or the moon changes the sky of this page only.
    root.querySelector('[data-lp-sky]').addEventListener('click', () => {
        const page = document.documentElement;
        page.dataset.daypart = page.dataset.daypart === 'night' ? 'day' : 'night';
    });

    root.querySelectorAll('[data-lp-tabs]').forEach((box) => startTabs(box, animate));
    startChecklist(root.querySelector('[data-lp-checklist]'), root.querySelector('[data-lp-ready]'));
    startTopics(root.querySelector('[data-lp-topics]'), [...root.querySelectorAll('#faq-list [data-topic]')]);

    if (animate) {
        const revealObserver = new IntersectionObserver((entries) => {
            entries.forEach(({ target, isIntersecting }) => {
                if (!isIntersecting) return;
                target.classList.add('is-visible');
                revealObserver.unobserve(target);
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        root.querySelectorAll('[data-lp-reveal]').forEach((element) => revealObserver.observe(element));

        // Count up the real service count once it is in view.
        root.querySelectorAll('[data-lp-count]').forEach((element) => {
            const counter = new IntersectionObserver(([entry]) => {
                if (!entry.isIntersecting) return;
                counter.disconnect();
                countUp(element, Number(element.dataset.lpCount));
            });
            counter.observe(element);
        });

        // The sample ticket goes through the statuses; its stops follow.
        const chip = root.querySelector('[data-lp-status-cycle]');
        const stops = [...root.querySelectorAll('[data-lp-pass-stops] li')];
        cycleStatusChip(chip, readStatuses(chip, 'lpStatusCycle'), (index) => {
            stops.forEach((stop, i) => stop.classList.toggle('is-done', i <= index));
        });

        startBoat(root.querySelector('[data-lp-bay]'));
        startScan(root.querySelector('[data-lp-scan]'), [...root.querySelectorAll('[data-lp-scan-step]')], root.querySelector('[data-lp-scan-play]'));
    }
}
