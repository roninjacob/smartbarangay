import test from 'node:test';
import assert from 'node:assert/strict';
import { bodyState, dayLabel, isNearBottom, isSendShortcut, manilaDay, messagesToAdd, ownSiteLink, startsGroup } from '../../resources/js/message-thread-helpers.js';

test('only newer, well-formed messages are added, oldest first', () => {
    const parts = [{ text: 'Hi', href: null }];
    const update = [{ id: 7, parts }, { id: 5, parts }, { id: 6, parts }, { id: 8 }, { id: '9', parts }, null];
    assert.deepEqual(messagesToAdd(update, 5).map((message) => message.id), [6, 7]);
    assert.deepEqual(messagesToAdd(undefined, 5), []);
});

test('messages of one sender within 5 minutes share one header', () => {
    const previous = { author: 'You', day: '2026-12-15', group: '2026-12-15T01:00:00+00:00' };
    const message = (change = {}) => ({ author: 'You', day: '2026-12-15', iso: '2026-12-15T01:05:00+00:00', ...change });
    assert.equal(startsGroup(previous, message()), false);
    assert.equal(startsGroup(previous, message({ iso: '2026-12-15T01:05:01+00:00' })), true);
    assert.equal(startsGroup(previous, message({ author: 'Barangay Calayo Office' })), true);
    assert.equal(startsGroup(previous, message({ day: '2026-12-16' })), true);
    assert.equal(startsGroup(undefined, message()), true);
});

test('day separators use Philippine time', () => {
    assert.equal(manilaDay(new Date('2026-12-15T15:59:59Z')), '2026-12-15');
    assert.equal(manilaDay(new Date('2026-12-15T16:00:00Z')), '2026-12-16');
    assert.equal(dayLabel('2026-12-16', '2026-12-16'), 'Today');
    assert.equal(dayLabel('2026-12-31', '2027-01-01'), 'Yesterday');
    assert.equal(dayLabel('2026-12-15', '2026-12-17'), 'Dec 15, 2026');
});

test('the page follows new messages only from the bottom of the list', () => {
    assert.equal(isNearBottom({ scrollTop: 560, clientHeight: 400, scrollHeight: 1000 }), true);
    assert.equal(isNearBottom({ scrollTop: 300, clientHeight: 400, scrollHeight: 1000 }), false);
    assert.equal(isNearBottom({ scrollTop: 0, clientHeight: 400, scrollHeight: 200 }), true);
});

test('the counter warns near the limit and an empty box cannot be sent', () => {
    assert.deepEqual(bodyState('', 1000), { label: '0 / 1000', near: false, empty: true });
    assert.deepEqual(bodyState(' \n ', 1000), { label: '3 / 1000', near: false, empty: true });
    assert.deepEqual(bodyState('a'.repeat(899), 1000), { label: '899 / 1000', near: false, empty: false });
    assert.deepEqual(bodyState('a'.repeat(900), 1000), { label: '900 / 1000', near: true, empty: false });
});

test('Ctrl or Cmd with Enter sends; Enter alone does not', () => {
    assert.equal(isSendShortcut({ key: 'Enter', ctrlKey: true }), true);
    assert.equal(isSendShortcut({ key: 'Enter', metaKey: true }), true);
    assert.equal(isSendShortcut({ key: 'Enter' }), false);
    assert.equal(isSendShortcut({ key: 'a', ctrlKey: true }), false);
    assert.equal(isSendShortcut({ key: 'Enter', ctrlKey: true, isComposing: true }), false);
});

test('only links to this website are followed', () => {
    const origin = 'https://smartbarangay.site';
    assert.equal(ownSiteLink(`${origin}/resident/profile`, origin), `${origin}/resident/profile`);
    for (const href of ['https://evil.test/', 'javascript:alert(1)', 'http://smartbarangay.site/', '//evil.test', 'x']) {
        assert.equal(ownSiteLink(href, origin), null, href);
    }
});
