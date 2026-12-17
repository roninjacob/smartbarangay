// Pure rule for the Same-day booking preview: the same closing time as App\Support\SameDayBooking::closesAt().
const toMinutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

const clock = (minutes) => `${Math.floor(minutes / 60) % 12 || 12}:${String(minutes % 60).padStart(2, '0')} ${minutes < 720 ? 'AM' : 'PM'}`;

/** "45 minutes", "1 hour" or "1 hour 30 minutes". */
export function duration(minutes) {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours ? `${hours} ${hours === 1 ? 'hour' : 'hours'}` : '', rest || !hours ? `${rest} ${rest === 1 ? 'minute' : 'minutes'}` : ''].filter(Boolean).join(' ');
}

/** Whole minutes from 0 to max, or null while the typed value is not valid. */
export function validMinutes(value, max = 480) {
    return /^\d{1,3}$/.test(String(value).trim()) && Number(value) <= max ? Number(value) : null;
}

/** { text, problem } for one session; `start` and `end` are "HH:MM". */
export function closingText(rule, minutes, start, end) {
    const length = toMinutes(end) - toMinutes(start);
    if (rule !== 'session_start' && minutes === null) return { text: 'Enter the minutes', problem: true };
    if (rule === 'before_end' && minutes > length) return { text: `Too long: this session is ${duration(length)}`, problem: true };
    const closes = { before_start: Math.max(0, toMinutes(start) - minutes), before_end: toMinutes(end) - minutes }[rule] ?? toMinutes(start);

    return { text: closes === 0 ? 'No same-day booking' : `Closes at ${clock(closes)}`, problem: false };
}
