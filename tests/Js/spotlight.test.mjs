import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spotPosition, tiltAngles } from '../../resources/js/spotlight-helpers.js';

const box = { left: 100, top: 50, width: 200, height: 100 };

test('the light sits under the pointer, measured from the card', () => {
    assert.deepEqual(spotPosition(box, 130.4, 70), { x: '30px', y: '20px' });
});

test('the tilt is flat in the middle and never past its limit', () => {
    assert.deepEqual(tiltAngles(box, 200, 100), { x: 0, y: 0 });
    assert.deepEqual(tiltAngles(box, 300, 50), { x: 6, y: 6 });
    assert.deepEqual(tiltAngles(box, 9999, 9999, 4), { x: -4, y: 4 });
    assert.deepEqual(tiltAngles({ left: 0, top: 0, width: 0, height: 0 }, 5, 5), { x: 0, y: 0 });
});
