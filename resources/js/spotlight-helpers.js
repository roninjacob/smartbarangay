// Pure helpers para sa ilaw na sumusunod sa mouse. Walang DOM, kaya may unit tests sa tests/Js.

/** Kung nasaan ang pointer sa loob ng box, bilang CSS lengths para sa --spot-x at --spot-y. */
export function spotPosition(rect, clientX, clientY) {
    return { x: `${Math.round(clientX - rect.left)}px`, y: `${Math.round(clientY - rect.top)}px` };
}

/** Maliit na 3D tilt sa degrees: 0 sa gitna ng box, hanggang `max` sa gilid. */
export function tiltAngles(rect, clientX, clientY, max = 6) {
    if (!rect.width || !rect.height) return { x: 0, y: 0 };
    const clamp = (value) => Math.max(-0.5, Math.min(0.5, value));
    const round = (value) => Math.round(value * 100) / 100 || 0;

    return {
        x: round(-clamp((clientY - rect.top) / rect.height - 0.5) * 2 * max),
        y: round(clamp((clientX - rect.left) / rect.width - 0.5) * 2 * max),
    };
}
