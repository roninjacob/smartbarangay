import assert from 'node:assert/strict';
import test from 'node:test';
import { closingText, duration, isShortNotice, minimumFor, validMinutes } from '../../resources/js/same-day-booking-helpers.js';

const text = (...args) => closingText(...args).text;

test('each choice gives the closing time of a session', () => {
    assert.equal(text('session_start', null, '08:00', '12:00'), 'Closes at 8:00 AM');
    assert.equal(text('session_start', 30, '13:00', '17:00'), 'Closes at 1:00 PM');
    assert.equal(text('before_start', 30, '08:00', '12:00'), 'Closes at 7:30 AM');
    assert.equal(text('before_end', 60, '13:00', '17:00'), 'Closes at 4:00 PM');
    assert.equal(text('before_end', 30, '08:00', '12:00'), 'Closes at 11:30 AM');
});

test('a closing time at or before midnight means no same-day booking', () => {
    assert.equal(text('before_start', 480, '08:00', '12:00'), 'No same-day booking');
    assert.equal(text('before_start', 480, '07:00', '12:00'), 'No same-day booking');
});

test('minutes longer than the session, or missing, are a problem', () => {
    assert.deepEqual(closingText('before_end', 241, '08:00', '12:00'), { text: 'Too long: this session is 4 hours', problem: true });
    assert.equal(text('before_end', 240, '08:00', '12:00'), 'Closes at 8:00 AM');
    assert.equal(closingText('before_start', null, '08:00', '12:00').problem, true);
});

test('before the end starts at 30 minutes and warns under 60', () => {
    assert.deepEqual(['session_start', 'before_start', 'before_end'].map(minimumFor), [0, 0, 30]);
    assert.deepEqual(['29', '30', '0'].map((value) => validMinutes(value, 480, minimumFor('before_end'))), [null, 30, null]);
    assert.equal(text('before_end', null, '08:00', '12:00'), 'Enter at least 30 minutes');
    assert.deepEqual([null, 30, 59, 60].map((minutes) => isShortNotice('before_end', minutes)), [false, true, true, false]);
    assert.equal(isShortNotice('before_start', 30), false);
});

test('minutes are whole numbers from 0 to 480 and read as words', () => {
    assert.deepEqual(['0', '480', '481', '-1', '1.5', ''].map((value) => validMinutes(value)), [0, 480, null, null, null, null]);
    assert.deepEqual([45, 60, 90, 1, 0].map(duration), ['45 minutes', '1 hour', '1 hour 30 minutes', '1 minute', '0 minutes']);
});
