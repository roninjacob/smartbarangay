// Pure rule para sa preview ng Same-day booking: parehong closing time ng
// App\Support\SameDayBooking::closesAt().
const toMinutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

const clock = (minutes) => `${Math.floor(minutes / 60) % 12 || 12}:${String(minutes % 60).padStart(2, '0')} ${minutes < 720 ? 'AM' : 'PM'}`;

/** "45 minutes", "1 hour" o "1 hour 30 minutes". */
export function duration(minutes) {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours ? `${hours} ${hours === 1 ? 'hour' : 'hours'}` : '', rest || !hours ? `${rest} ${rest === 1 ? 'minute' : 'minutes'}` : ''].filter(Boolean).join(' ');
}

/** Kailangan ng "Before the session ends" ng kahit 30 minutes, para may oras makapunta ang residents. */
export const minimumFor = (rule) => (rule === 'before_end' ? 30 : 0);

/** Puwede ang kulang sa isang oras bago matapos, pero may warning kay admin. */
export const isShortNotice = (rule, minutes) => rule === 'before_end' && minutes !== null && minutes < 60;

/** Buong minutes mula min hanggang max, o null habang hindi valid ang tinype. */
export function validMinutes(value, max = 480, min = 0) {
    return /^\d{1,3}$/.test(String(value).trim()) && Number(value) >= min && Number(value) <= max ? Number(value) : null;
}

/** { text, problem } para sa isang session; "HH:MM" ang `start` at `end`. */
export function closingText(rule, minutes, start, end) {
    const length = toMinutes(end) - toMinutes(start);
    if (rule !== 'session_start' && minutes === null) return { text: rule === 'before_end' ? 'Enter at least 30 minutes' : 'Enter the minutes', problem: true };
    if (rule === 'before_end' && minutes > length) return { text: `Too long: this session is ${duration(length)}`, problem: true };
    const closes = { before_start: Math.max(0, toMinutes(start) - minutes), before_end: toMinutes(end) - minutes }[rule] ?? toMinutes(start);

    return { text: closes === 0 ? 'No same-day booking' : `Closes at ${clock(closes)}`, problem: false };
}
