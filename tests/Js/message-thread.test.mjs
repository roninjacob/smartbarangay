import test from 'node:test';
import assert from 'node:assert/strict';
import { messagesToAdd, ownSiteLink, remainingText } from '../../resources/js/message-thread-helpers.js';

test('only newer, well-formed messages are added, oldest first', () => {
    const parts = [{ text: 'Hi', href: null }];
    const update = [{ id: 7, parts }, { id: 5, parts }, { id: 6, parts }, { id: 8 }, { id: '9', parts }, null];
    assert.deepEqual(messagesToAdd(update, 5).map((message) => message.id), [6, 7]);
    assert.deepEqual(messagesToAdd(undefined, 5), []);
});

test('the counter speaks up only near the limit', () => {
    assert.equal(remainingText(100, 1000), '');
    assert.equal(remainingText(880, 1000), ' 120 left.');
    assert.equal(remainingText(1001, 1000), ' 0 left.');
});

test('only links to this website are followed', () => {
    const origin = 'https://smartbarangay.site';
    assert.equal(ownSiteLink(`${origin}/resident/profile`, origin), `${origin}/resident/profile`);
    for (const href of ['https://evil.test/', 'javascript:alert(1)', 'http://smartbarangay.site/', '//evil.test', 'x']) {
        assert.equal(ownSiteLink(href, origin), null, href);
    }
});
