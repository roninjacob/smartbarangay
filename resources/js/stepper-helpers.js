// Pure rule for the − / + number steppers (x-ui stepper markup in the schedules day panel): move by one step and
// stay inside the input's own min and max. The server still validates the submitted number.
export function stepValue(value, step, min, max) {
    const current = Number.parseInt(value, 10);
    const low = Number.isFinite(min) ? min : 0;
    const next = (Number.isFinite(current) ? current : low) + step;
    const high = Number.isFinite(max) ? max : Number.MAX_SAFE_INTEGER;
    return Math.min(high, Math.max(low, next));
}
