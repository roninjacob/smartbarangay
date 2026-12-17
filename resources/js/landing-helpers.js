// Pure helpers for the public landing page; kept DOM-free so they can be unit tested.

export function nextCycleIndex(index, length) {
    if (!Number.isInteger(length) || length <= 0) return 0;
    return (index + 1) % length;
}

// Ease-out count-up; always lands exactly on the real target value.
export function countUpValue(target, progress) {
    const total = Math.max(0, Math.floor(Number(target) || 0));
    const clamped = Math.min(1, Math.max(0, progress));
    if (clamped >= 1) return total;
    return Math.round(total * (1 - (1 - clamped) ** 3));
}

export function headerIsCondensed(scrollY, threshold = 12) {
    return scrollY > threshold;
}

// Where the hero boat sails next (percent of the width). It stays on the open water left of the barangay hall and
// ignores tiny moves, so it never jitters.
export function boatCourse(from, wanted, min = 8, max = 62) {
    const to = Math.round(Math.min(max, Math.max(min, Number(wanted) || 0)));
    return Math.abs(to - from) < 4 ? null : { to, way: to < from ? -1 : 1 };
}

// Arrow keys, Home and End move between tabs; any other key is left alone.
export function tabIndexAfterKey(key, index, length) {
    if (key === 'ArrowRight' || key === 'ArrowDown') return (index + 1) % length;
    if (key === 'ArrowLeft' || key === 'ArrowUp') return (index - 1 + length) % length;
    if (key === 'Home') return 0;
    if (key === 'End') return length - 1;
    return null;
}

export function readyMessage(done, total) {
    if (done <= 0) return 'start';
    return done >= total ? 'done' : 'some';
}
