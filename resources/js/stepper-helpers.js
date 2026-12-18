// Pure rule para sa − / + number steppers (x-ui stepper sa schedules day panel): isang step ang galaw at nasa
// loob ng min at max ng input. Server pa rin ang nagva-validate ng number.
export function stepValue(value, step, min, max) {
    const current = Number.parseInt(value, 10);
    const low = Number.isFinite(min) ? min : 0;
    const next = (Number.isFinite(current) ? current : low) + step;
    const high = Number.isFinite(max) ? max : Number.MAX_SAFE_INTEGER;
    return Math.min(high, Math.max(low, next));
}
