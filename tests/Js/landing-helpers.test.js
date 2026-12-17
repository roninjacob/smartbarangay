import test from 'node:test';
import assert from 'node:assert/strict';
import { boatCourse, countUpValue, headerIsCondensed, nextCycleIndex, readyMessage, tabIndexAfterKey } from '../../resources/js/landing-helpers.js';

test('status preview cycles through every label and wraps around', () => {
    assert.deepEqual([0, 1, 2, 3].map((i) => nextCycleIndex(i, 4)), [1, 2, 3, 0]);
    assert.equal(nextCycleIndex(3, 0), 0);
});

test('count-up starts at zero, rises monotonically and ends on the exact real value', () => {
    const values = [0, 0.25, 0.5, 0.75, 1].map((p) => countUpValue(7, p));
    assert.equal(values[0], 0);
    assert.equal(values.at(-1), 7);
    values.slice(1).forEach((value, i) => assert.ok(value >= values[i]));
    assert.equal(countUpValue(7, 3), 7);
    assert.equal(countUpValue('bad', 1), 0);
});

test('header condenses only after scrolling past the threshold', () => {
    assert.equal(headerIsCondensed(0), false);
    assert.equal(headerIsCondensed(12), false);
    assert.equal(headerIsCondensed(40), true);
});

test('the boat turns towards its course, stays on open water and ignores tiny moves', () => {
    assert.deepEqual(boatCourse(16, 50), { to: 50, way: 1 });
    assert.deepEqual(boatCourse(50, 20), { to: 20, way: -1 });
    assert.deepEqual(boatCourse(16, 99), { to: 62, way: 1 });
    assert.equal(boatCourse(16, 18), null);
});

test('arrow keys, Home and End move between tabs and wrap around', () => {
    assert.equal(tabIndexAfterKey('ArrowRight', 3, 4), 0);
    assert.equal(tabIndexAfterKey('ArrowLeft', 0, 4), 3);
    assert.equal(tabIndexAfterKey('End', 0, 4), 3);
    assert.equal(tabIndexAfterKey('Tab', 1, 4), null);
});

test('the checklist message follows how much is ready', () => {
    assert.deepEqual([0, 2, 5].map((done) => readyMessage(done, 5)), ['start', 'some', 'done']);
});
