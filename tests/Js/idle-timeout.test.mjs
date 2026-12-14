import { test } from 'node:test';
import assert from 'node:assert/strict';
import { idlePlan, sharedDeadline, signInUrl, timeLeft } from '../../resources/js/idle-timeout-helpers.js';

const MINUTE = 60000;

test('the warning starts two minutes before the deadline and ends at it', () => {
    assert.deepEqual(idlePlan(0, 30 * MINUTE, 2 * MINUTE), { state: 'active', wait: 28 * MINUTE });
    assert.deepEqual(idlePlan(28 * MINUTE, 30 * MINUTE, 2 * MINUTE), { state: 'warn', wait: 1000 });
    assert.deepEqual(idlePlan(30 * MINUTE - 300, 30 * MINUTE, 2 * MINUTE), { state: 'warn', wait: 300 });
    assert.equal(idlePlan(30 * MINUTE, 30 * MINUTE, 2 * MINUTE).state, 'ended');
    assert.equal(idlePlan(90 * MINUTE, 30 * MINUTE, 2 * MINUTE).state, 'ended', 'a computer that slept is past the deadline');
});

test('time left reads naturally', () => {
    assert.equal(timeLeft(2 * MINUTE), '2 minutes');
    assert.equal(timeLeft(65000), '1 minute 5 seconds');
    assert.equal(timeLeft(1000), '1 second');
    assert.equal(timeLeft(-5), '0 seconds');
});

test('another tab can only move the deadline later, never past the limit', () => {
    const now = 1000 * MINUTE;
    const current = now + MINUTE;
    assert.equal(sharedDeadline(current, String(now + 30 * MINUTE), now, 30 * MINUTE), now + 30 * MINUTE);
    assert.equal(sharedDeadline(current, String(now), now, 30 * MINUTE), current);
    for (const bad of [null, '', 'abc', String(now + 900 * MINUTE)]) assert.equal(sharedDeadline(current, bad, now, 30 * MINUTE), current);
});

test('the sign-in address stays on this site and carries the reason', () => {
    assert.equal(signInUrl('https://x.test/login', 'https://x.test', true), 'https://x.test/login?signed_out=idle');
    assert.equal(signInUrl('/login', 'https://x.test', false), 'https://x.test/login');
    assert.equal(signInUrl('https://evil.test/login', 'https://x.test', true), 'https://x.test/login');
});
