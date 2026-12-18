// Ilaw na sumusunod sa mouse (spotlight.css) sa cards, table rows at banners, sa app at landing page. Isang
// listener para sa buong page, hanggang isang update bawat frame, at sa totoong mouse lang. Kapag reduced
// motion, walang sumusunod: nasa taas lang ng card ang ilaw.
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

// Isang beses lang lumalabas ang calendar days kapag binuksan ang buwan, hindi na ulit pagkatapos pumili ng
// araw.
if (!window.location.hash) document.querySelector('[data-calendar-grid]')?.classList.add('is-entering');
