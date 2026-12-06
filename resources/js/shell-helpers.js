// Pure helpers for the authenticated shell and the motion utilities (unit-tested in tests/Js/shell-helpers.test.js).

export const RAIL_MIN = 992;
export const FULL_MIN = 1200;
export const REVEAL_STAGGER_LIMIT = 8;

// The sidebar is an icon rail from 992px to 1199px unless the user chose otherwise; at 1200px and wider it
// is full unless the user chose the rail. Below 992px it is an off-canvas drawer, never a rail.
// layouts/app.blade.php repeats this rule inline so the first paint is already correct.
export function sidebarIsRail(width, preference) {
    if (width < RAIL_MIN) return false;
    if (preference === 'rail') return true;
    if (preference === 'full') return false;
    return width < FULL_MIN;
}

export function nextSidebarPreference(isRail) {
    return isRail ? 'full' : 'rail';
}

// Position of an item in a staggered reveal; long lists stop growing the delay after a few items.
export function revealIndex(index, limit = REVEAL_STAGGER_LIMIT) {
    if (!Number.isInteger(index) || index < 0) return 0;
    return Math.min(index, limit);
}
