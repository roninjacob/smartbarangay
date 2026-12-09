import test from 'node:test';
import assert from 'node:assert/strict';
import {
    busyLabel, errorSummaryTitle, formSnapshot, isDirty, isLockableForm, isTrackedField, leavesPage, needsErrorSummary,
} from '../../resources/js/form-helpers.js';
import { MIN_LENGTH, STRENGTH_LABELS, passwordChecks, passwordStrength } from '../../resources/js/password-helpers.js';
import { ACCOUNT_THEME_STORAGE_KEY, THEME_STORAGE_KEY, errorPageTheme } from '../../resources/js/theme-toggle-helpers.js';

test('only data-changing forms are locked while sending', () => {
    assert.equal(isLockableForm({ method: 'POST' }), true);
    assert.equal(isLockableForm({ method: 'post' }), true);
    assert.equal(isLockableForm({ method: 'get' }), false, 'search and filter forms stay free');
    assert.equal(isLockableForm({}), false);
    assert.equal(isLockableForm({ method: 'post', optOut: true }), false);
    assert.equal(isLockableForm({ method: 'post', handledElsewhere: true }), false);
    assert.equal(isLockableForm({ method: 'post', target: '_blank' }), false, 'a new tab never blocks this page');
});

test('busy labels follow the action, and an explicit label wins', () => {
    assert.equal(busyLabel('', 'PUT'), 'Saving…');
    assert.equal(busyLabel(undefined, 'patch'), 'Saving…');
    assert.equal(busyLabel('', 'DELETE'), 'Removing…');
    assert.equal(busyLabel('', ''), 'Submitting…');
    assert.equal(busyLabel('Changing password…', 'PUT'), 'Changing password…');
});

test('snapshots ignore the CSRF token, the method override and files', () => {
    assert.equal(isTrackedField('_token'), false);
    assert.equal(isTrackedField('_method'), false);
    assert.equal(isTrackedField('photo', 'file'), false);
    assert.equal(isTrackedField(''), false);
    assert.equal(isTrackedField('name'), true);
    const before = formSnapshot([['_token', 'a'], ['name', 'Clearance'], ['fee', '50']]);
    assert.equal(formSnapshot([['_token', 'b'], ['name', 'Clearance'], ['fee', '50']]), before, 'a new token is not a change');
    assert.equal(formSnapshot([['name', 'Clearance'], ['fee', '50'], ['upload', { name: 'scan.pdf' }]]), before, 'files are not tracked');
    assert.equal(isDirty(before, formSnapshot([['name', 'Clearance'], ['fee', '75']])), true);
    assert.equal(isDirty(before, before), false);
});

test('the unsaved-changes question only appears when the page really changes', () => {
    const currentHref = 'https://sb.test/admin/services/3/edit?step=1';
    assert.equal(leavesPage({ href: '/admin/services', currentHref }), true);
    assert.equal(leavesPage({ href: 'https://example.org/', currentHref }), true);
    assert.equal(leavesPage({ href: '#fees', currentHref }), false, 'same-page anchor');
    assert.equal(leavesPage({ href: '/admin/services', currentHref, target: '_blank' }), false);
    assert.equal(leavesPage({ href: '/files/a.pdf', currentHref, download: true }), false);
    assert.equal(leavesPage({ href: '/admin/services', currentHref, modified: true }), false, 'Ctrl/Cmd-click opens a new tab');
    assert.equal(leavesPage({ href: 'mailto:office@example.test', currentHref }), false);
    assert.equal(leavesPage({ href: '', currentHref }), false);
});

test('error summary appears for long forms with several errors, or when a form asks for it', () => {
    assert.equal(needsErrorSummary(0, 12), false);
    assert.equal(needsErrorSummary(1, 12), false);
    assert.equal(needsErrorSummary(2, 12), true);
    assert.equal(needsErrorSummary(3, 4), false, 'short forms point at the field instead');
    assert.equal(needsErrorSummary(1, 3, true), true);
    assert.equal(errorSummaryTitle(1), 'Please fix 1 field before saving.');
    assert.equal(errorSummaryTitle(3), 'Please fix 3 fields before saving.');
});

test('password rules mirror Password::defaults() (8+ characters, a letter, a number)', () => {
    assert.equal(MIN_LENGTH, 8);
    assert.deepEqual(passwordChecks(''), { length: false, letters: false, numbers: false, different: false, match: false });
    assert.deepEqual(passwordChecks('abc12345', { current: 'old-pass1', confirmation: 'abc12345' }),
        { length: true, letters: true, numbers: true, different: true, match: true });
    assert.equal(passwordChecks('abc1234').length, false);
    assert.equal(passwordChecks('ñandú2026').letters, true, 'letters from any language count, as on the server');
    assert.equal(passwordChecks('Same-pass1', { current: 'Same-pass1' }).different, false);
    assert.equal(passwordChecks('Pass12345', { confirmation: 'Pass1234' }).match, false);
});

test('strength hint is a gentle guide, never a rule', () => {
    assert.equal(passwordStrength(''), '');
    assert.equal(passwordStrength('abc12'), 'weak');
    assert.equal(passwordStrength('abcdefghij'), 'weak', 'one kind of character');
    assert.equal(passwordStrength('abcdefg1'), 'fair');
    assert.equal(passwordStrength('abcdefghij12'), 'fair');
    assert.equal(passwordStrength('Abcdefghij12'), 'good');
    assert.equal(passwordStrength('Abcdefghij12!xyz'), 'strong');
    assert.ok(Object.keys(STRENGTH_LABELS).every((level) => STRENGTH_LABELS[level].endsWith('password')));
});

test('error pages pick the account theme, then the browser choice, then the OS setting', () => {
    assert.notEqual(ACCOUNT_THEME_STORAGE_KEY, THEME_STORAGE_KEY);
    assert.equal(errorPageTheme('dark', 'light', false), 'dark');
    assert.equal(errorPageTheme(null, 'dark', false), 'dark');
    assert.equal(errorPageTheme(null, null, true), 'dark');
    assert.equal(errorPageTheme(null, null, false), 'light');
    assert.equal(errorPageTheme('purple', undefined, false), 'light', 'unknown values are ignored');
});
