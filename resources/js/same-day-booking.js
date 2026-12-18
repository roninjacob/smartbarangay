import { closingText, duration, isShortNotice, minimumFor, validMinutes } from './same-day-booking-helpers';

// Schedules page ni admin, Same-day booking: ipinapakita ang closing time ng bawat session habang pumipili si
// admin. Chine-check ulit ng server.
const form = document.querySelector('[data-same-day] form');

if (form) {
    const input = form.querySelector('[name="same_day_minutes"]');
    const hint = form.querySelector('[data-same-day-duration]');
    const warning = form.querySelector('[data-same-day-warning]');
    const range = hint.textContent;
    const update = () => {
        const rule = form.querySelector('[name="same_day_rule"]:checked')?.value;
        if (!rule) return;
        const minutes = validMinutes(input.value, Number(input.max), minimumFor(rule));
        input.min = minimumFor(rule);
        warning.hidden = !isShortNotice(rule, minutes);
        // Hindi dapat pigilan ng nakatagong field ang pag-send ng form.
        input.disabled = rule === 'session_start';
        hint.textContent = minutes ? `= ${duration(minutes)}` : range;
        form.querySelectorAll('[data-same-day-session]').forEach((row) => {
            const { text, problem } = closingText(rule, minutes, row.dataset.start, row.dataset.end);
            const closes = row.querySelector('[data-same-day-closes]');
            if (closes.textContent !== text) closes.textContent = text;
            row.classList.toggle('is-problem', problem);
        });
    };
    form.addEventListener('input', update);
    form.addEventListener('change', (event) => {
        // Kapag lumipat sa choice na mas mataas ang minimum, doon magsisimula imbes na error.
        if (event.target.name === 'same_day_rule' && Number(input.value) < minimumFor(event.target.value)) input.value = minimumFor(event.target.value);
        update();
    });
    window.addEventListener('pageshow', update);
    update();
}
