import { headerIsCondensed } from './landing-helpers';
import { countUp, prefersReducedMotion } from './motion';
import { nextSidebarPreference, revealIndex, sidebarIsRail } from './shell-helpers';

// Presentation-only behaviour for the authenticated shell. The server renders the final layout; the only
// size change made here is the sidebar rail, which the user switches explicitly.

// Sidebar width: icon rail or full (from 992px). The toggle stores the choice in this browser only.
const root = document.documentElement;
const railToggle = document.querySelector('[data-app-rail-toggle]');
const sidebar = document.getElementById('app-sidebar');
if (railToggle && sidebar) {
    const readPreference = () => { try { return localStorage.getItem('sb-sidebar'); } catch { return null; } };
    const applyRail = () => {
        const rail = sidebarIsRail(window.innerWidth, readPreference());
        root.toggleAttribute('data-sidebar-rail', rail);
        railToggle.setAttribute('aria-expanded', String(!rail));
        railToggle.setAttribute('aria-label', rail ? 'Expand navigation' : 'Collapse navigation');
        // Icon-only links keep their accessible name; a tooltip shows it to pointer users.
        sidebar.querySelectorAll('.app-nav-link').forEach((link) => {
            const label = link.querySelector('.app-nav-label')?.textContent.trim();
            if (rail && label) link.title = label; else link.removeAttribute('title');
        });
    };
    const setPreference = (preference) => {
        try { localStorage.setItem('sb-sidebar', preference); } catch { /* storage unavailable: this page only */ }
    };
    railToggle.addEventListener('click', () => {
        setPreference(nextSidebarPreference(root.hasAttribute('data-sidebar-rail')));
        applyRail();
    });
    // A submenu cannot open inside the rail: expand the sidebar first, then open it.
    sidebar.querySelectorAll('.app-nav-submenu > summary').forEach((summary) => {
        summary.addEventListener('click', (event) => {
            if (!root.hasAttribute('data-sidebar-rail')) return;
            event.preventDefault();
            setPreference('full');
            applyRail();
            summary.parentElement.open = true;
        });
    });
    window.addEventListener('resize', applyRail, { passive: true });
    applyRail();
}

// Reveal: [data-reveal] elements rise in once when they enter the viewport; siblings inside a
// [data-reveal-group] are staggered. Nothing is hidden before this runs, and reduced motion skips it.
const revealTargets = document.querySelectorAll('[data-reveal]');
if (revealTargets.length && !prefersReducedMotion() && 'IntersectionObserver' in window) {
    document.querySelectorAll('[data-reveal-group]').forEach((group) => {
        group.querySelectorAll(':scope > [data-reveal]').forEach((item, index) => item.style.setProperty('--reveal-i', revealIndex(index)));
    });
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-revealed');
            observer.unobserve(entry.target);
        });
    }, { rootMargin: '0px 0px -8% 0px' });
    revealTargets.forEach((target) => observer.observe(target));
}

// Topbar: a background fades in after scrolling. Only real scroll events toggle it, never page load.
const topbar = document.querySelector('[data-app-topbar]');
if (topbar) {
    window.addEventListener('scroll', () => topbar.classList.toggle('is-scrolled', headerIsCondensed(window.scrollY, 4)), { passive: true });
}

// Sidebar: remember the scroll position across pages (restored inline before paint) and fade the bottom
// edge only while more items are below.
const navScroll = document.querySelector('[data-app-sidebar-scroll]');
if (navScroll) {
    const updateFade = () => navScroll.classList.toggle('has-more', navScroll.scrollTop + navScroll.clientHeight < navScroll.scrollHeight - 2);
    navScroll.addEventListener('scroll', () => {
        updateFade();
        try { sessionStorage.setItem('sb-nav-scroll', String(Math.round(navScroll.scrollTop))); } catch { /* storage unavailable */ }
    }, { passive: true });
    window.addEventListener('resize', updateFade, { passive: true });
    updateFade();
}

// Dashboards: a short intro (staggered rise, count-up, bar fill) at most once per browser session.
const dashboard = document.querySelector('.app-main .dash-hero')?.closest('.app-main');
if (dashboard && !prefersReducedMotion()) {
    let firstVisit = true;
    try {
        firstVisit = !sessionStorage.getItem('sb-dash-intro');
        sessionStorage.setItem('sb-dash-intro', '1');
    } catch { /* storage unavailable: play once for this page */ }
    if (firstVisit) {
        dashboard.classList.add('dash-motion');
        dashboard.querySelectorAll('[data-count-to]').forEach((element) => countUp(element, Number(element.dataset.countTo)));
        dashboard.querySelectorAll('[data-status-bars]').forEach((bars) => {
            requestAnimationFrame(() => requestAnimationFrame(() => bars.classList.add('is-filled')));
        });
    }
}
