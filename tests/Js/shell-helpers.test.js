import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { nextSidebarPreference, revealIndex, sidebarIsRail } from '../../resources/js/shell-helpers.js';

test('the sidebar is never a rail on phones and portrait tablets', () => {
    for (const preference of [null, 'rail', 'full']) {
        assert.equal(sidebarIsRail(390, preference), false);
        assert.equal(sidebarIsRail(991, preference), false);
    }
});

test('from 992px to 1199px the rail is the default; from 1200px the full sidebar is', () => {
    assert.equal(sidebarIsRail(992, null), true);
    assert.equal(sidebarIsRail(1199, 'unknown'), true);
    assert.equal(sidebarIsRail(1200, null), false);
    assert.equal(sidebarIsRail(1440, null), false);
});

test('an explicit choice wins at every width from 992px', () => {
    assert.equal(sidebarIsRail(1024, 'full'), false);
    assert.equal(sidebarIsRail(1440, 'rail'), true);
    assert.equal(nextSidebarPreference(true), 'full');
    assert.equal(nextSidebarPreference(false), 'rail');
});

test('the pre-paint script in the base layout applies the same rule', () => {
    const layout = readFileSync(new URL('../../resources/views/layouts/app.blade.php', import.meta.url), 'utf8');
    assert.match(layout, /w>=992&&\(p==='rail'\|\|\(p!=='full'&&w<1200\)\)/);
    assert.match(layout, /localStorage\.getItem\('sb-sidebar'\)/);
});

test('reveal stagger index is clamped and safe for bad input', () => {
    assert.deepEqual([0, 1, 5, 8, 20].map((i) => revealIndex(i)), [0, 1, 5, 8, 8]);
    assert.equal(revealIndex(-1), 0);
    assert.equal(revealIndex(2.5), 0);
    assert.equal(revealIndex(12, 3), 3);
});
