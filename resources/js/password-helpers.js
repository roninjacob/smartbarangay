// Pure helpers for the Change password card (06H). They mirror Password::defaults() in AppServiceProvider
// (8+ characters, a letter, a number); the server always decides.

export const MIN_LENGTH = 8;

/** Which rules the typed passwords meet. "different" and "match" stay false until there is something to compare. */
export function passwordChecks(password, { current = '', confirmation = '' } = {}) {
    const value = String(password ?? '');
    return {
        length: [...value].length >= MIN_LENGTH,
        letters: /\p{L}/u.test(value),
        numbers: /\p{N}/u.test(value),
        different: value !== '' && current !== '' && value !== current,
        match: value !== '' && confirmation !== '' && value === confirmation,
    };
}

/** A rough strength hint: '' (nothing typed), weak, fair, good or strong. Never a reason to reject. */
export function passwordStrength(password) {
    const value = String(password ?? '');
    if (value === '') return '';
    const length = [...value].length;
    const kinds = [/\p{Ll}/u, /\p{Lu}/u, /\p{N}/u, /[^\p{L}\p{N}]/u].filter((pattern) => pattern.test(value)).length;
    if (length < MIN_LENGTH || kinds < 2) return 'weak';
    const score = (length >= 12 ? 1 : 0) + (length >= 16 ? 1 : 0) + (kinds >= 3 ? 1 : 0) + (kinds === 4 ? 1 : 0);
    return score >= 3 ? 'strong' : score === 2 ? 'good' : 'fair';
}

export const STRENGTH_LABELS = { weak: 'Weak password', fair: 'Fair password', good: 'Good password', strong: 'Strong password' };
