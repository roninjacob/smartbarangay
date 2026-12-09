import test from 'node:test';
import assert from 'node:assert/strict';
import {
    RECENT_KEY, clearRecent, countLabel, createDebouncer, createRequestGate, flattenGroups, highlightParts,
    isSearchShortcut, nextIndex, normalizeTerm, readRecent, saveRecent, shouldSuggest,
} from '../../resources/js/global-search-helpers.js';

function fakeTimers() {
    let next = 1;
    const pending = new Map();
    return {
        set: (fn, ms) => { const id = next++; pending.set(id, { fn, ms }); return id; },
        clear: (id) => pending.delete(id),
        runAll() { for (const [id, { fn }] of [...pending]) { pending.delete(id); fn(); } },
        get size() { return pending.size; },
        get lastDelay() { return [...pending.values()].at(-1)?.ms; },
    };
}

function memoryStorage(initial = {}) {
    const data = new Map(Object.entries(initial));
    return {
        getItem: (key) => (data.has(key) ? data.get(key) : null),
        setItem: (key, value) => data.set(key, String(value)),
        removeItem: (key) => data.delete(key),
        data,
    };
}

test('normalizeTerm trims, collapses spaces and caps at 100 characters', () => {
    assert.equal(normalizeTerm('  juan   dela\tcruz '), 'juan dela cruz');
    assert.equal(normalizeTerm(null), '');
    assert.equal(normalizeTerm('a'.repeat(150)).length, 100);
});

test('shouldSuggest needs at least 2 characters after trimming', () => {
    assert.equal(shouldSuggest(''), false);
    assert.equal(shouldSuggest(' j '), false);
    assert.equal(shouldSuggest('ju'), true);
});

test('debouncer runs once with the last value after the wait, and cancel drops it', () => {
    const timers = fakeTimers();
    const calls = [];
    const debounced = createDebouncer((term) => calls.push(term), 250, timers);
    debounced.call('ju');
    debounced.call('jua');
    debounced.call('juan');
    assert.equal(timers.size, 1);
    assert.equal(timers.lastDelay, 250);
    assert.equal(debounced.pending, true);
    timers.runAll();
    assert.deepEqual(calls, ['juan']);
    assert.equal(debounced.pending, false);
    debounced.call('maria');
    debounced.cancel();
    timers.runAll();
    assert.deepEqual(calls, ['juan']);
});

test('request gate aborts the previous request and only the newest is current', () => {
    const controllers = [];
    const gate = createRequestGate(() => { const controller = new AbortController(); controllers.push(controller); return controller; });
    const first = gate.begin();
    const second = gate.begin();
    assert.equal(controllers[0].signal.aborted, true);
    assert.equal(first.isCurrent(), false);
    assert.equal(second.isCurrent(), true);
    gate.abort();
    assert.equal(controllers[1].signal.aborted, true);
    assert.equal(second.isCurrent(), false);
});

test('highlightParts marks every typed word, ignores case and keeps the text intact', () => {
    assert.deepEqual(highlightParts('Juan Dela Cruz', 'dela juan'), [
        { text: 'Juan', match: true }, { text: ' ', match: false }, { text: 'Dela', match: true }, { text: ' Cruz', match: false },
    ]);
    assert.deepEqual(highlightParts('Clearance', 'x'), [{ text: 'Clearance', match: false }]);
    assert.deepEqual(highlightParts('', 'ju'), []);
    const parts = highlightParts('<img src=x onerror=alert(1)> Juan', 'juan');
    assert.equal(parts.map((part) => part.text).join(''), '<img src=x onerror=alert(1)> Juan');
    assert.deepEqual(parts.at(-1), { text: 'Juan', match: true });
});

test('highlightParts treats regular-expression characters as plain text', () => {
    assert.deepEqual(highlightParts('Ana 100% (A+)', '(a+'), [{ text: 'Ana 100% ', match: false }, { text: '(A+', match: true }, { text: ')', match: false }]);
});

test('nextIndex wraps around and starts from the first or last option', () => {
    assert.equal(nextIndex(-1, 3, 1), 0);
    assert.equal(nextIndex(-1, 3, -1), 2);
    assert.equal(nextIndex(2, 3, 1), 0);
    assert.equal(nextIndex(0, 3, -1), 2);
    assert.equal(nextIndex(1, 0, 1), -1);
});

test('flattenGroups keeps display order and drops malformed items', () => {
    const items = flattenGroups([
        { key: 'requests', items: [{ title: '#1', url: '/a' }, { title: 2, url: '/b' }] },
        { key: 'pages', items: [{ title: 'Reports', url: '/r' }] },
        { key: 'broken' },
    ]);
    assert.deepEqual(items.map((item) => [item.group, item.title]), [['requests', '#1'], ['pages', 'Reports']]);
    assert.deepEqual(flattenGroups(null), []);
});

test('countLabel reads naturally for screen readers', () => {
    assert.equal(countLabel(0), 'No results');
    assert.equal(countLabel(1), '1 result');
    assert.equal(countLabel(5), '5 results');
    assert.equal(countLabel(undefined), 'No results');
});

test('Ctrl+K always opens search; "/" only when not typing in a field', () => {
    assert.equal(isSearchShortcut({ key: 'k', ctrlKey: true, target: { tagName: 'INPUT' } }), true);
    assert.equal(isSearchShortcut({ key: 'K', metaKey: true, target: { tagName: 'BODY' } }), true);
    assert.equal(isSearchShortcut({ key: 'k', ctrlKey: true, shiftKey: true }), false);
    assert.equal(isSearchShortcut({ key: '/', target: { tagName: 'BODY' } }), true);
    assert.equal(isSearchShortcut({ key: '/', target: { tagName: 'TEXTAREA' } }), false);
    assert.equal(isSearchShortcut({ key: '/', target: { tagName: 'DIV', isContentEditable: true } }), false);
    assert.equal(isSearchShortcut({ key: 'k' }), false);
});

test('recent searches are newest first, unique, at most five, and clearable', () => {
    const storage = memoryStorage();
    for (const term of ['juan', 'maria', 'JUAN', 'x', 'pedro', 'ana', 'ben', 'carlo']) saveRecent(storage, term);
    assert.deepEqual(readRecent(storage), ['carlo', 'ben', 'ana', 'pedro', 'JUAN']);
    assert.deepEqual(clearRecent(storage), []);
    assert.equal(storage.data.has(RECENT_KEY), false);
});

test('recent searches survive broken or blocked storage', () => {
    assert.deepEqual(readRecent(memoryStorage({ [RECENT_KEY]: '{not json' })), []);
    assert.deepEqual(readRecent(memoryStorage({ [RECENT_KEY]: '{"a":1}' })), []);
    const blocked = { getItem() { throw new Error('blocked'); }, setItem() { throw new Error('blocked'); }, removeItem() { throw new Error('blocked'); } };
    assert.deepEqual(readRecent(blocked), []);
    assert.deepEqual(saveRecent(blocked, 'juan'), ['juan']); // shown for now, simply not kept
    assert.deepEqual(clearRecent(blocked), []);
    assert.deepEqual(readRecent(null), []);
});

test('debouncer default timers work when called as methods (no "Illegal invocation")', async () => {
    const calls = [];
    const debounced = createDebouncer((term) => calls.push(term), 5);
    debounced.call('ju');
    debounced.call('juan');
    await new Promise((resolve) => setTimeout(resolve, 30));
    assert.deepEqual(calls, ['juan']);
});
