import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import {
    DRAFT_MAX_AGE_MS, DRAFT_PREFIX, draftStore, isTrackedField, leaveQuestion, otherUnsaved, readFields, saveQuestion, trackChanges, writeFields,
} from '../../resources/js/unsaved-helpers.js';

// The Same-day booking form: the minutes field is switched off by a script when "When the session starts" is chosen.
const sameDayForm = () => [
    { name: '_token', type: 'hidden', value: 'a' },
    { name: 'same_day_rule', type: 'radio', value: 'session_start', checked: true },
    { name: 'same_day_rule', type: 'radio', value: 'before_end', checked: false },
    { name: 'same_day_minutes', type: 'number', value: '90', disabled: false },
];
const source = (section, dirty, extra = {}) => ({ section, form: { section }, dirty: () => dirty, keepsDraft: true, ...extra });

function fakeStorage() {
    const items = new Map();

    return { get length() { return items.size; }, key: (index) => [...items.keys()][index] ?? null, getItem: (key) => items.get(key) ?? null,
        setItem: (key, value) => items.set(key, String(value)), removeItem: (key) => items.delete(key), items };
}

test('what scripts set while the page starts is not a change (the cause of the false question)', () => {
    const form = sameDayForm();
    const changes = trackChanges(() => readFields(form));
    form[3].disabled = true; // same-day-booking.js runs after the first snapshot
    assert.equal(changes.dirty(), false);
    changes.settle();
    changes.touch(); // the person clicks into the form
    assert.equal(changes.dirty(), false, 'using the form without changing it is clean');
});

test('a script change before the person uses the form is never unsaved work, even without settling', () => {
    const form = sameDayForm();
    const changes = trackChanges(() => readFields(form));
    form[3].value = '120';
    assert.equal(changes.dirty(), false);
    changes.touch();
    assert.equal(changes.dirty(), false);
});

test('a real change is unsaved and changing it back is clean again', () => {
    const form = sameDayForm();
    const changes = trackChanges(() => readFields(form));
    changes.touch();
    form[3].value = '60';
    assert.equal(changes.dirty(), true);
    form[3].value = '90';
    assert.equal(changes.dirty(), false);
    form[1].checked = false;
    form[2].checked = true;
    assert.equal(changes.dirty(), true);
    changes.saved();
    assert.equal(changes.dirty(), false, 'saved values are the new starting point');
});

test('a form shown again with errors still holds unsaved answers', () => {
    assert.equal(trackChanges(() => ({}), { unsaved: true }).dirty(), true);
});

test('tokens, hidden fields, passwords and files are never read', () => {
    for (const field of [{ name: '_token', type: 'text' }, { name: 'edit_revision', type: 'hidden' }, { name: 'password', type: 'password' },
        { name: 'scan', type: 'file' }, { name: '', type: 'text' }]) assert.equal(isTrackedField(field), false, field.name);
    assert.deepEqual(readFields([{ name: 'name', type: 'text', value: 'Clearance' }, { name: 'secret', type: 'password', value: 'x' }]), { 'name#0': 'Clearance' });
});

test('saving a form never asks about that form itself', () => {
    const sameDay = source('Same-day booking', true);
    assert.equal(saveQuestion(otherUnsaved([sameDay], sameDay.form)), null);
    assert.equal(saveQuestion(otherUnsaved([source('Office hours', false)], {})), null, 'an unchanged form elsewhere does not matter');
});

test('saving while another form has changes names that section', () => {
    const question = saveQuestion(otherUnsaved([source('Same-day booking', true), source('Office hours', false)], {}));
    assert.equal(question.title, 'You have unsaved changes in Same-day booking. Save this anyway?');
    assert.match(question.detail, /restore it later/);
    assert.match(saveQuestion([source('A', true), source('B', true), source('C', true)]).title, /in A, B and C\./);
});

test('leaving asks only when something is unsaved, and never promises a copy that is not kept', () => {
    assert.equal(leaveQuestion(otherUnsaved([source('Office hours', false)])), null);
    assert.equal(leaveQuestion([source('Office hours', true)]).title, 'Leave without saving?');
    assert.match(leaveQuestion([source('Document details', true, { keepsDraft: false })]).detail, /will be lost/);
});

test('a draft is saved per account, page and form, then restored', () => {
    const storage = fakeStorage();
    const store = draftStore(() => storage, 7);
    const form = sameDayForm();
    form[1].checked = false;
    form[2].checked = true;
    form[3].value = '45';
    assert.equal(store.save('/admin/schedules/calendar', 'same-day-booking', readFields(form)), true);
    assert.ok(storage.items.has(`${DRAFT_PREFIX}7:/admin/schedules/calendar:same-day-booking`));
    assert.equal(draftStore(() => storage, 8).load('/admin/schedules/calendar', 'same-day-booking'), null, 'another account never sees it');

    const fresh = sameDayForm();
    fresh[3].disabled = true;
    const changed = [];
    writeFields(fresh, store.load('/admin/schedules/calendar', 'same-day-booking').data, (control) => {
        changed.push(control.name);
        if (control.value === 'before_end') { fresh[1].checked = false; fresh[3].disabled = false; fresh[3].value = '30'; } // what the page script does
    });
    assert.deepEqual([fresh[1].checked, fresh[2].checked, fresh[3].value], [false, true, '45']);
    assert.deepEqual(changed, ['same_day_rule', 'same_day_minutes']);
});

test('a draft goes away after a successful save or Discard, and stays when the save failed', () => {
    const store = draftStore(fakeStorageOnce(), 7);
    store.save('/p', 'a', { x: '1' }, true);
    store.settle(false);
    assert.equal(store.load('/p', 'a').sent, false, 'not saved: offered again');
    store.settle(true);
    assert.notEqual(store.load('/p', 'a'), null, 'a later success belongs to another form');
    store.save('/p', 'a', { x: '1' }, true);
    store.save('/p', 'b', { y: '1' });
    store.settle(true);
    assert.equal(store.load('/p', 'a'), null);
    assert.notEqual(store.load('/p', 'b'), null, 'the other unsaved form keeps its draft');
    store.remove('/p', 'b');
    assert.equal(store.load('/p', 'b'), null);
});

test('drafts end after 24 hours', () => {
    const storage = fakeStorage();
    let now = 1_000_000;
    const store = draftStore(() => storage, 7, () => now);
    store.save('/p', 'a', { x: '1' });
    now += DRAFT_MAX_AGE_MS - 1;
    assert.notEqual(store.load('/p', 'a'), null);
    now += 1;
    assert.equal(store.load('/p', 'a'), null);
    storage.setItem('sb-idle-deadline', '5');
    draftStore(() => storage, 9, () => now).purge();
    assert.deepEqual([...storage.items.keys()], ['sb-idle-deadline'], 'expired drafts are deleted, nothing else');
});

test('blocked or broken storage never breaks the page', () => {
    const blocked = draftStore(() => { throw new Error('blocked'); }, 7);
    assert.equal(blocked.save('/p', 'a', {}), false);
    assert.equal(blocked.load('/p', 'a'), null);
    assert.doesNotThrow(() => { blocked.purge(); blocked.settle(true); blocked.remove('/p', 'a'); });
    const storage = fakeStorage();
    storage.setItem(`${DRAFT_PREFIX}7:/p:a`, '{broken');
    assert.equal(draftStore(() => storage, 7).load('/p', 'a'), null);
});

test('no script or page asks with the browser\'s own "Leave site?" box', () => {
    const root = new URL('../../resources/', import.meta.url);
    for (const folder of ['js', 'views']) {
        for (const file of readdirSync(new URL(folder, root), { recursive: true })) {
            if (!/\.(js|php)$/.test(file)) continue;
            assert.doesNotMatch(readFileSync(new URL(`${folder}/${file.replaceAll('\\', '/')}`, root), 'utf8'), /beforeunload/, file);
        }
    }
});

function fakeStorageOnce() {
    const storage = fakeStorage();

    return () => storage;
}
