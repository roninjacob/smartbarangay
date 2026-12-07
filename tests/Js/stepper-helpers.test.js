import test from 'node:test';
import assert from 'node:assert/strict';
import { stepValue } from '../../resources/js/stepper-helpers.js';

test('steps by one and stays inside min and max', () => {
    assert.equal(stepValue('20', 1, 1, 100), 21);
    assert.equal(stepValue('20', -1, 1, 100), 19);
    assert.equal(stepValue('1', -1, 1, 100), 1);
    assert.equal(stepValue('100', 1, 1, 100), 100);
    assert.equal(stepValue('3', -1, 3, NaN), 3);
});

test('an empty or invalid field starts from the minimum', () => {
    assert.equal(stepValue('', 1, 2, 10), 3);
    assert.equal(stepValue('abc', -1, 2, 10), 2);
});
