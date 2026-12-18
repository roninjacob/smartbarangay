import { countUpValue, nextCycleIndex } from './landing-helpers';

// Shared na motion helpers: iisang implementation lang ng bawat animation sa app. Iniiwan nila ang value
// galing sa server kapag reduced motion.

export const COUNT_DURATION = 600;

export function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

// Binibilang pataas ang whole number mula zero, tapos ibinabalik ang eksaktong text galing sa server.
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

// Number text gaya ng sa server: optional na prefix, thousands separators at fixed decimals.
export function formatCount(value, decimals = 0, prefix = '') {
    return prefix + value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

// Count-up: 900ms na cubic ease-out mula zero hanggang data-count (data-pre, data-dec), tapos ang eksaktong
// text galing sa server. Agad ang final text kapag reduced motion.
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

// Pang-design na status chip na umiikot sa totoong status labels (landing at account pages lang).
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
