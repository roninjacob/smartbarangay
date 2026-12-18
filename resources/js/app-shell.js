import { countUpTo, prefersReducedMotion } from './motion';
import { nextSidebarPreference, revealIndex, sidebarIsRail } from './shell-helpers';

// Display lang ito para sa shell ng naka-sign in. Server ang gumagawa ng layout; ang tanging palit ng laki
// dito ay ang sidebar rail, na pinipili ng user.

// Lapad ng sidebar: icon rail o full (mula 992px). Sa browser na ito lang sine-save ang pinili.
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
        // May accessible name pa rin ang icon-only links; may tooltip para sa mouse users.
        sidebar.querySelectorAll('.app-nav-link').forEach((link) => {
            const label = link.querySelector('.app-nav-label')?.textContent.trim();
            if (rail && label) link.title = label; else link.removeAttribute('title');
        });
    };
    const setPreference = (preference) => {
        try { localStorage.setItem('sb-sidebar', preference); } catch { /* walang storage: sa page na ito lang */ }
    };
    railToggle.addEventListener('click', () => {
        setPreference(nextSidebarPreference(root.hasAttribute('data-sidebar-rail')));
        applyRail();
    });
    // Hindi mabubuksan ang submenu sa loob ng rail: palakihin muna ang sidebar, tapos buksan.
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

// Reveal: ang [data-reveal] items ay umaangat nang isang beses kapag nakita sa screen; may pagitan ang
// magkakatabi sa loob ng [data-reveal-group]. Nakatago lang sila sa motion.css habang tumatakbo ito
// (html.js).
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
} else {
    revealTargets.forEach((target) => target.classList.add('is-revealed'));
}

// Count-up numbers ([data-count]) at charts (.chart: lumalaki ang bars, gumuguhit ang lines, umiikot ang
// donut) ay nagsisimula kapag kita na ang isang-kapat, isang beses lang. Kapag reduced motion, agad ang buo.
const drawChart = (chart) => {
    chart.classList.add('drawn');
    chart.querySelectorAll('.seg[data-dash]').forEach((segment) => { segment.style.strokeDasharray = segment.dataset.dash; });
};
const fire = (element) => (element.hasAttribute('data-count') ? countUpTo(element) : drawChart(element));
const motionTargets = document.querySelectorAll('.sb-app [data-count], .sb-app .chart');
if ('IntersectionObserver' in window && !prefersReducedMotion()) {
    const drawObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            drawObserver.unobserve(entry.target);
            fire(entry.target);
        });
    }, { threshold: 0.25 });
    motionTargets.forEach((element) => drawObserver.observe(element));
} else {
    document.querySelectorAll('.sb-app .chart').forEach(drawChart);
}
root.classList.add('motion-ready');

// Sidebar: tinatandaan ang scroll position sa bawat page (ibinabalik bago mag-paint) at may fade sa baba
// habang may items pa sa ilalim.
const navScroll = document.querySelector('[data-app-sidebar-scroll]');
if (navScroll) {
    const updateFade = () => navScroll.classList.toggle('has-more', navScroll.scrollTop + navScroll.clientHeight < navScroll.scrollHeight - 2);
    navScroll.addEventListener('scroll', () => {
        updateFade();
        try { sessionStorage.setItem('sb-nav-scroll', String(Math.round(navScroll.scrollTop))); } catch { /* walang storage */ }
    }, { passive: true });
    window.addEventListener('resize', updateFade, { passive: true });
    updateFade();
}
