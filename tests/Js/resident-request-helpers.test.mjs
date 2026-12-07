import test from 'node:test';
import assert from 'node:assert/strict';
import { formatFileSize, matchesServiceSearch } from '../../resources/js/resident-request-helpers.js';

test('file sizes read in KB below one megabyte and MB above', () => {
    assert.equal(formatFileSize(655360), '640 KB');
    assert.equal(formatFileSize(1258291), '1.2 MB');
    assert.equal(formatFileSize(10), '1 KB');
    assert.equal(formatFileSize(-1), '');
    assert.equal(formatFileSize(Number.NaN), '');
});

test('service search matches every word, ignoring case and order', () => {
    const text = 'barangay clearance for employment and official transactions.';
    assert.equal(matchesServiceSearch(text, ''), true);
    assert.equal(matchesServiceSearch(text, 'Clearance'), true);
    assert.equal(matchesServiceSearch(text, 'employment clearance'), true);
    assert.equal(matchesServiceSearch(text, 'residency'), false);
});
