// Pure helpers for the mouse-following light. No DOM access here, so they are unit-tested in tests/Js.

/** Where the pointer is inside a box, as CSS lengths for --spot-x and --spot-y. */
export function spotPosition(rect, clientX, clientY) {
    return { x: `${Math.round(clientX - rect.left)}px`, y: `${Math.round(clientY - rect.top)}px` };
}

/** A small 3D tilt in degrees: 0 in the middle of the box, at most `max` at its edges. */
export function tiltAngles(rect, clientX, clientY, max = 6) {
    if (!rect.width || !rect.height) return { x: 0, y: 0 };
    const clamp = (value) => Math.max(-0.5, Math.min(0.5, value));
    const round = (value) => Math.round(value * 100) / 100 || 0;

    return {
        x: round(-clamp((clientY - rect.top) / rect.height - 0.5) * 2 * max),
        y: round(clamp((clientX - rect.left) / rect.width - 0.5) * 2 * max),
    };
}
