import test from 'node:test';
import assert from 'node:assert/strict';
import { badgeLabel, createPoller, matchesReservation, newItems, nextDelay, reservationIdFromPath, toastPlan, toastsToClose } from '../../resources/js/notification-live-helpers.js';

function fakeDoc(state = 'visible') {
    const listeners = new Set();
    return {
        visibilityState: state,
        addEventListener: (name, fn) => name === 'visibilitychange' && listeners.add(fn),
        removeEventListener: (name, fn) => listeners.delete(fn),
        set(stateValue) { this.visibilityState = stateValue; listeners.forEach((fn) => fn()); },
        get listenerCount() { return listeners.size; },
    };
}

function fakeTimers() {
    let next = 1;
    const pending = new Map();
    return {
        setTimer: (fn, ms) => { const id = next++; pending.set(id, { fn, ms }); return id; },
        clearTimer: (id) => pending.delete(id),
        pending,
        async fire() { const [[id, { fn }]] = [...pending]; pending.delete(id); await fn(); },
    };
}

test('backoff doubles after errors and is capped', () => {
    assert.equal(nextDelay(0), 30000);
    assert.equal(nextDelay(1), 60000);
    assert.equal(nextDelay(2), 120000);
    assert.equal(nextDelay(9), 300000);
    assert.equal(nextDelay(-1), 30000);
});

test('polling runs only while visible, stops when hidden and resumes when visible', async () => {
    const doc = fakeDoc('visible');
    const timers = fakeTimers();
    let calls = 0;
    const poller = createPoller({ doc, setTimer: timers.setTimer, clearTimer: timers.clearTimer,
        fetchSummary: async () => { calls++; return { unread: 0, items: [] }; }, onSummary: () => {} });
    assert.equal(timers.pending.size, 1);
    assert.equal([...timers.pending.values()][0].ms, 30000);
    await timers.fire();
    assert.equal(calls, 1);
    assert.equal(timers.pending.size, 1, 'next poll scheduled');

    doc.set('hidden');
    assert.equal(timers.pending.size, 0, 'no timer while hidden');
    await poller.tick();
    assert.equal(calls, 1, 'a stray tick while hidden does not fetch');

    doc.set('visible');
    assert.equal(timers.pending.size, 1, 'resumes on visible');
    poller.stop();
    assert.equal(timers.pending.size, 0);
    assert.equal(doc.listenerCount, 0);
});

test('a hidden page never starts polling', () => {
    const doc = fakeDoc('hidden');
    const timers = fakeTimers();
    createPoller({ doc, setTimer: timers.setTimer, clearTimer: timers.clearTimer, fetchSummary: async () => ({}), onSummary: () => {} });
    assert.equal(timers.pending.size, 0);
});

test('errors back off and a success resets the delay', async () => {
    const doc = fakeDoc('visible');
    const timers = fakeTimers();
    let fail = true;
    const poller = createPoller({ doc, setTimer: timers.setTimer, clearTimer: timers.clearTimer,
        fetchSummary: async () => { if (fail) throw new Error('offline'); return { unread: 1, items: [] }; }, onSummary: () => {} });
    await timers.fire();
    assert.equal(poller.failures, 1);
    assert.equal([...timers.pending.values()][0].ms, 60000);
    await timers.fire();
    assert.equal([...timers.pending.values()][0].ms, 120000);
    fail = false;
    await timers.fire();
    assert.equal(poller.failures, 0);
    assert.equal([...timers.pending.values()][0].ms, 30000);
    poller.stop();
});

test('only items newer than the last seen one and not shown yet become toasts', () => {
    const items = [
        { id: 'b', title: 'B', message: '', created_at: '2026-12-04T10:00:02Z', reservation_id: null },
        { id: 'a', title: 'A', message: '', created_at: '2026-12-04T10:00:01Z', reservation_id: 7 },
        { id: 'old', title: 'Old', message: '', created_at: '2026-12-04T09:00:00Z', reservation_id: null },
    ];
    assert.deepEqual(newItems(items, '2026-12-04T10:00:00Z').map((item) => item.id), ['a', 'b']);
    assert.deepEqual(newItems(items, '2026-12-04T10:00:00Z', new Set(['a'])).map((item) => item.id), ['b']);
    assert.deepEqual(newItems(items, '2026-12-04T10:00:02Z'), []);
    assert.deepEqual(newItems(null, '2026-12-04T10:00:00Z'), []);
    assert.deepEqual(newItems([{ id: 1, created_at: 'x' }], 'x'), [], 'malformed items are ignored');
});

test('the update banner is only for the reservation shown on the page', () => {
    assert.equal(reservationIdFromPath('/resident/reservations/12'), 12);
    assert.equal(reservationIdFromPath('/admin/reservations/5'), 5);
    assert.equal(reservationIdFromPath('/resident/request-status/9'), 9);
    assert.equal(reservationIdFromPath('/resident/reservations/12/document-preview'), null);
    assert.equal(reservationIdFromPath('/resident/reservations'), null);
    assert.equal(reservationIdFromPath('/privacy'), null);
    const items = [{ id: 'x', reservation_id: 12 }, { id: 'y', reservation_id: null }];
    assert.equal(matchesReservation(items, 12), true);
    assert.equal(matchesReservation(items, 13), false);
    assert.equal(matchesReservation(items, null), false);
});

test('badge label caps at 99+', () => {
    assert.equal(badgeLabel(0), '0');
    assert.equal(badgeLabel(7), '7');
    assert.equal(badgeLabel(120), '99+');
    assert.equal(badgeLabel(-3), '0');
});

test('a burst of new items becomes at most three toasts, with a summary first', () => {
    const items = ['a', 'b', 'c', 'd', 'e'].map((id) => ({ id, title: `T-${id}`, message: `M-${id}` }));
    assert.deepEqual(toastPlan(items.slice(0, 3)).map((t) => t.title), ['T-a', 'T-b', 'T-c']);
    const plan = toastPlan(items);
    assert.equal(plan.length, 3);
    assert.equal(plan[0].title, '3 more notifications');
    assert.deepEqual(plan.slice(1).map((t) => t.title), ['T-d', 'T-e']);
    assert.deepEqual(toastPlan(null), []);
});

test('the oldest toasts close so no more than three are stacked', () => {
    assert.equal(toastsToClose(0), 0);
    assert.equal(toastsToClose(2), 0);
    assert.equal(toastsToClose(3), 1);
    assert.equal(toastsToClose(5), 3);
    assert.equal(toastsToClose(-1), 0);
});

test('items created in the same second keep the server order (newest first) when turned oldest first', () => {
    const at = '2026-12-08T06:00:01Z';
    const items = [5, 4, 3, 2, 1].map((n) => ({ id: `n${n}`, title: `T${n}`, created_at: at }));
    assert.deepEqual(newItems(items, '2026-12-08T06:00:00Z').map((i) => i.id), ['n1', 'n2', 'n3', 'n4', 'n5']);
    assert.deepEqual(toastPlan(newItems(items, '2026-12-08T06:00:00Z')).map((t) => t.title), ['3 more notifications', 'T4', 'T5']);
});
