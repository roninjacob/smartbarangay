// Pure helpers para sa shell at motion utilities (may unit tests sa tests/Js/shell-helpers.test.js).

export const RAIL_MIN = 992;
export const FULL_MIN = 1200;
export const REVEAL_STAGGER_LIMIT = 8;

// Icon rail ang sidebar mula 992px hanggang 1199px maliban kung iba ang pinili ng user; sa 1200px pataas,
// full maliban kung rail ang pinili. Sa ilalim ng 992px, off-canvas drawer at hindi rail. Inuulit ito ng
// layouts/app.blade.php inline para tama na sa unang paint.
export function sidebarIsRail(width, preference) {
    if (width < RAIL_MIN) return false;
    if (preference === 'rail') return true;
    if (preference === 'full') return false;
    return width < FULL_MIN;
}

export function nextSidebarPreference(isRail) {
    return isRail ? 'full' : 'rail';
}

// Puwesto ng item sa staggered reveal; humihinto ang pagtaas ng delay pagkatapos ng ilang items.
export function revealIndex(index, limit = REVEAL_STAGGER_LIMIT) {
    if (!Number.isInteger(index) || index < 0) return 0;
    return Math.min(index, limit);
}
