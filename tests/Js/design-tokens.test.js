import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// Direction D tokens: every text/background pair the components use passes WCAG AA (4.5:1) in both themes,
// and chart colours reach 3:1 against the card. Reads resources/css/tokens.css directly.
const css = readFileSync(new URL('../../resources/css/tokens.css', import.meta.url), 'utf8');

function block(selector) {
    const start = css.indexOf(selector + ' {');
    assert.ok(start >= 0, `missing ${selector}`);
    return css.slice(start, css.indexOf('\n}', start));
}

function tokens(body) {
    const map = {};
    for (const [, name, value] of body.matchAll(/(--ds-[\w-]+):\s*(#[0-9A-Fa-f]{6})\s*;/g)) map[name] = value;
    return map;
}

const light = tokens(block(':root'));
const dark = { ...light, ...tokens(block(':root[data-bs-theme="dark"]')) };

function luminance(hex) {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a, b) {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}

const textPairs = [
    ['--ds-ink', '--ds-page'], ['--ds-text', '--ds-surface'], ['--ds-muted', '--ds-surface'], ['--ds-muted', '--ds-page'],
    ['--ds-primary', '--ds-surface'], ['--ds-primary-strong', '--ds-tint'], ['--ds-on-solid', '--ds-solid'],
    ['--ds-on-solid', '--ds-solid-hover'], ['--ds-on-danger', '--ds-danger-solid'], ['--ds-danger-text', '--ds-surface'],
    ['--ds-accent-text', '--ds-accent-tint'], ['--ds-side-text', '--ds-side-bg'], ['--ds-side-muted', '--ds-side-bg'],
    ['--ds-side-active-text', '--ds-side-active-bg'],
    ...['pending', 'under-review', 'approved', 'ready', 'completed', 'rejected', 'cancelled'].map((s) => [`--ds-st-${s}-fg`, `--ds-st-${s}-bg`]),
    ...['available', 'few', 'full', 'closed'].map((s) => [`--ds-av-${s}-fg`, `--ds-av-${s}-bg`]),
];

for (const [theme, map] of [['light', light], ['dark', dark]]) {
    test(`${theme}: every text pair passes WCAG AA`, () => {
        for (const [fg, bg] of textPairs) {
            assert.ok(map[fg] && map[bg], `${theme} is missing ${fg} or ${bg}`);
            const ratio = contrast(map[fg], map[bg]);
            assert.ok(ratio >= 4.5, `${theme} ${fg} on ${bg} is ${ratio.toFixed(2)}:1`);
        }
    });

    test(`${theme}: chart colours reach 3:1 against the card`, () => {
        for (let i = 1; i <= 7; i += 1) {
            const ratio = contrast(map[`--ds-c${i}`], map['--ds-surface']);
            assert.ok(ratio >= 3, `${theme} --ds-c${i} is ${ratio.toFixed(2)}:1`);
        }
    });
}

test('every light token that changes in dark mode has a dark value', () => {
    const themed = ['--ds-page', '--ds-surface', '--ds-ink', '--ds-text', '--ds-muted', '--ds-primary', '--ds-solid', '--ds-side-bg',
        '--ds-st-pending-fg', '--ds-av-full-bg', '--ds-c1', '--ds-logo-tile'];
    const darkOnly = tokens(block(':root[data-bs-theme="dark"]'));
    for (const name of themed) assert.ok(darkOnly[name], `${name} has no dark value`);
});
