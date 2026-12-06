import { countUpValue, nextCycleIndex } from './landing-helpers';

// Shared motion helpers: every animated effect in the app has exactly one implementation here.
// All of them leave the server-rendered value in place when motion is reduced.

export const COUNT_DURATION = 600;

export function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

// Counts a whole number up from zero, then restores the exact server-rendered text.
export function countUp(element, target, duration = COUNT_DURATION) {
    if (!Number.isInteger(target) || target <= 0) return;
    const finalText = element.textContent;
    const startedAt = performance.now();
    element.textContent = '0';
    const tick = (now) => {
        const progress = (now - startedAt) / duration;
        element.textContent = progress >= 1 ? finalText : countUpValue(target, progress).toLocaleString('en-US');
        if (progress < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
}

// Number text as the server prints it: optional prefix, thousands separators, fixed decimals.
export function formatCount(value, decimals = 0, prefix = '') {
    return prefix + value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

// Mockup count-up: 900ms with a cubic ease-out from zero to data-count (data-pre, data-dec), then the exact
// server-rendered text. Reduced motion shows the final text at once.
export function countUpTo(element, duration = 900) {
    const end = Number.parseFloat(element.dataset.count);
    if (!Number.isFinite(end) || end <= 0 || prefersReducedMotion()) return;
    const finalText = element.textContent;
    const decimals = Number(element.dataset.dec || 0);
    const prefix = element.dataset.pre || '';
    let startedAt = null;
    const step = (now) => {
        startedAt ??= now;
        const progress = Math.min(1, (now - startedAt) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        element.textContent = progress >= 1 ? finalText : formatCount(end * eased, decimals, prefix);
        if (progress < 1) requestAnimationFrame(step);
    };
    element.textContent = formatCount(0, decimals, prefix);
    requestAnimationFrame(step);
}

// Decorative status chip that cycles through real status labels (landing and account pages only).
export function cycleStatusChip(chip, statuses, onStep = () => {}, interval = 2600) {
    if (!chip || statuses.length < 2) return;
    let index = 0;
    window.setInterval(() => {
        if (document.hidden) return;
        index = nextCycleIndex(index, statuses.length);
        chip.classList.add('is-changing');
        window.setTimeout(() => {
            chip.textContent = statuses[index].label;
            chip.dataset.tone = statuses[index].tone;
            chip.classList.remove('is-changing');
            onStep(index);
        }, 200);
    }, interval);
}

export function readStatuses(chip, attribute) {
    try { return JSON.parse(chip?.dataset[attribute] || '[]'); } catch { return []; }
}
