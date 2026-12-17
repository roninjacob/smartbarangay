// The light that follows the mouse (spotlight.css) on cards, table rows and banners, in the app and on the landing
// page. One listener for the whole page, at most one update per frame, and only for a real mouse. With reduced
// motion nothing follows: the light simply stays at the top of the card.
import { prefersReducedMotion } from './motion';
import { spotPosition, tiltAngles } from './spotlight-helpers';

const LIT = '.u-spot, [data-ambient], .dashboard-table > tbody > tr';

if (!prefersReducedMotion()) {
    let latest = null;
    const paint = () => {
        const { target, clientX, clientY } = latest;
        latest = null;
        if (!(target instanceof Element)) return;
        for (let item = target.closest(LIT); item; item = item.parentElement?.closest(LIT)) {
            const { x, y } = spotPosition(item.getBoundingClientRect(), clientX, clientY);
            item.style.setProperty('--spot-x', x);
            item.style.setProperty('--spot-y', y);
        }
        const stage = target.closest('[data-tilt-stage]');
        const tilted = stage?.querySelector('[data-tilt]');
        if (tilted) {
            const { x, y } = tiltAngles(stage.getBoundingClientRect(), clientX, clientY);
            tilted.style.setProperty('--tilt-x', `${x}deg`);
            tilted.style.setProperty('--tilt-y', `${y}deg`);
        }
    };
    document.addEventListener('pointermove', (event) => {
        if (event.pointerType !== 'mouse') return;
        if (latest === null) requestAnimationFrame(paint);
        latest = { target: event.target, clientX: event.clientX, clientY: event.clientY };
    }, { passive: true });
}

// The calendar days pop in once when a month opens, but not again after choosing a day in it.
if (!window.location.hash) document.querySelector('[data-calendar-grid]')?.classList.add('is-entering');
