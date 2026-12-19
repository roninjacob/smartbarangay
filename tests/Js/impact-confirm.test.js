import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../resources/js/impact-confirm.js', import.meta.url), 'utf8')
    .replace(/^import .*confirm-dialog.*$/m, '');

function page(fetch, askConfirm = () => true) {
    const form = {
        dataset: { impact: '/preview' }, date: '2026-12-24', saves: 0,
        addEventListener(type, listener) { this[type] = listener; },
        querySelector() { return null; },
        prepend(node) { this.error = node.textContent; },
        append(node) { this.token = node.value; },
        requestSubmit() { this.saves++; },
    };
    const document = {
        querySelectorAll: () => [form],
        createElement: () => ({
            dataset: {}, setAttribute() {},
            content: { querySelector: () => ({ dataset: { impactRevision: 'preview-1' } }) },
        }),
    };
    runInNewContext(script, {
        document, fetch, askConfirm,
        FormData: class { constructor() { return [['date', form.date]]; } },
    });
    form.send = () => form.submit({ preventDefault() {} });
    return form;
}

test('a failed preview never submits, and validation messages are shown as text', async () => {
    for (const status of [0, 302, 419, 422, 500]) {
        const form = page(() => ({ status, json: () => ({ errors: { date: ['Invalid date'] } }) }));
        await form.send();
        assert.equal(form.saves, 0);
        assert.ok(form.error);
        if (status === 422) assert.equal(form.error, 'Invalid date');
    }
    const offline = page(() => Promise.reject(new Error('offline')));
    await offline.send();
    assert.equal(offline.saves, 0);
});

test('only an accepted preview submits its revision, and each attempt checks again', async () => {
    let accept = true;
    const form = page(() => ({ status: 200, text: () => '' }), () => accept);
    await form.send();
    assert.equal(form.token, 'preview-1');
    accept = false;
    await form.send();
    assert.equal(form.saves, 1);
});

test('a no-impact preview is valid only for unchanged form values', async () => {
    const form = page(() => ({ status: 204 }));
    await form.send();
    assert.equal(form.saves, 1);
    const pending = form.send();
    form.date = '2026-12-25';
    await pending;
    assert.equal(form.saves, 1);
    assert.ok(form.error);
});
