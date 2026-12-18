// Pure helpers para sa Change password card. Kapareho ng Password::defaults() sa AppServiceProvider (8+
// characters, may letter at number); server pa rin ang masusunod.

export const MIN_LENGTH = 8;

/**
 * Aling rules ang naabot ng tinype na passwords. False ang "different" at "match" hangga't walang
 * maikukumpara.
 */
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

/** Tantiyang strength: '' (walang tinype), weak, fair, good o strong. Hindi dahilan para tanggihan. */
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
