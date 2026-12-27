// What the panel sends and how it reads the answers, under Node's test runner:
// `node --import ./tests/js/register.mjs --test tests/js`.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { HEADER, pairsOf, requestPreview } from '../../assets/src/lib/client.js';

/** A form as `pairsOf()` reads it: its elements, and the entries `FormData` gives of them. */
class Entries {
    constructor(form) {
        this.entries = form.elements.filter(({ name }) => name).map(({ name, value }) => [name, value]);
    }

    [Symbol.iterator]() {
        return this.entries[Symbol.iterator]();
    }
}

const pairs = (...elements) => pairsOf({ elements }, Entries);
const answer = (status, body, type = 'basic') => async () => ({ status, type, json: async () => body });
const ask = (fetcher, signal) => requestPreview('/render/note/page', [['a', '1']], signal, fetcher);

test('every text field is sent, in its order, even twice under one name', () => {
    assert.deepEqual(
        pairs(
            { name: 'a[]', value: '1', type: 'text' },
            { name: 'b', value: '', type: 'textarea' },
            { name: 'a[]', value: '2', type: 'checkbox' },
        ),
        [
            ['a[]', '1'],
            ['b', ''],
            ['a[]', '2'],
        ],
    );
});

test('files, passwords and the hidden method stay in the form', () => {
    assert.deepEqual(
        pairs(
            { name: 'file', value: { name: 'dice.png' }, type: 'file' },
            { name: 'secret', value: 'x', type: 'password' },
            { name: 'shown', value: 'x', type: 'text', autocomplete: 'current-password' },
            { name: 'chosen', value: 'x', type: 'text', autocomplete: 'section-a new-password' },
            { name: 'code', value: '123456', type: 'text', autocomplete: 'one-time-code' },
            { name: '_method', value: 'DELETE', type: 'hidden' },
            { name: 'title', value: 'Dice', type: 'text', autocomplete: '' },
        ),
        [['title', 'Dice']],
    );
});

test('the request says who sends it, and never follows a redirect', async () => {
    const { signal } = new AbortController();
    let sent = null;
    await ask(async (url, options) => {
        sent = { url, ...options };

        return { status: 200, json: async () => ({ html: '' }) };
    }, signal);

    assert.equal(sent.url, '/render/note/page');
    assert.equal(sent.method, 'POST');
    assert.equal(sent.headers[HEADER], '1');
    assert.equal(sent.headers['Content-Type'], 'application/json');
    assert.equal(sent.body, '{"fields":[["a","1"]]}');
    assert.equal(sent.redirect, 'manual');
    assert.equal(sent.credentials, 'same-origin');
    assert.equal(sent.cache, 'no-store');
    assert.equal(sent.signal, signal);
});

test('a page with its checks, or without', async () => {
    const checks = [{ level: 'error', message: 'No title.' }];

    assert.deepEqual(await ask(answer(200, { html: '<p>', checks })), { status: 'ok', html: '<p>', checks });
    assert.deepEqual(await ask(answer(200, { html: '', checks: null })), { status: 'ok', html: '', checks: null });
    assert.deepEqual(await ask(answer(200, { html: '', checks: 'x' })), { status: 'ok', html: '', checks: null });
});

test('each refusal has its message, and never the text of the server', async () => {
    for (const [status, expected] of [
        [404, 'gone'],
        [413, 'tooLarge'],
        [401, 'session'],
        [400, 'failed'],
        [403, 'failed'],
        [500, 'failed'],
    ]) {
        assert.deepEqual(await ask(answer(status, { error: 'SQLSTATE' })), { status: expected });
    }

    assert.deepEqual(await ask(answer(0, null, 'opaqueredirect')), { status: 'session' });
});

test('an answer that is no preview is a failure', async () => {
    assert.deepEqual(await ask(answer(200, null)), { status: 'failed' });
    assert.deepEqual(await ask(answer(200, { html: 1 })), { status: 'failed' });
    assert.deepEqual(
        await ask(async () => ({
            status: 200,
            json: async () => {
                throw new SyntaxError('<!doctype');
            },
        })),
        { status: 'failed' },
    );
    assert.deepEqual(
        await ask(async () => {
            throw new TypeError('offline');
        }),
        { status: 'failed' },
    );
});

test('an aborted request is thrown: the newer one answers', async () => {
    const controller = new AbortController();
    controller.abort();

    await assert.rejects(
        ask(async () => {
            throw new DOMException('aborted', 'AbortError');
        }, controller.signal),
        { name: 'AbortError' },
    );
});
