import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import PlaygroundController from '../../playground/assets/controllers/playground_controller.js';
import { address, isReadable } from '../../playground/assets/controllers/playground_core.js';
import { FakeElement, stimulate } from './fake.mjs';

const ORIGIN = 'https://example.com';

test('playground core: the address holds the choices in the place of a query', () => {
    assert.equal(
        address(`${ORIGIN}/try?old=1`, [
            ['props[loading]', '0'],
            ['props[loading]', '1'],
            ['props[a]', 'é&b'],
        ]),
        `${ORIGIN}/try?props%5Bloading%5D=0&props%5Bloading%5D=1&props%5Ba%5D=%C3%A9%26b`,
    );
});

test('playground core: a page of this site alone is read', () => {
    const page = { ok: true, url: `${ORIGIN}/try`, type: 'text/html; charset=UTF-8' };
    assert.equal(isReadable(page, ORIGIN), true);
    assert.equal(isReadable({ ...page, ok: false }, ORIGIN), false);
    assert.equal(isReadable({ ...page, type: 'application/json' }, ORIGIN), false);
    assert.equal(isReadable({ ...page, type: null }, ORIGIN), false);
    assert.equal(isReadable({ ...page, url: 'https://elsewhere.example/' }, ORIGIN), false);
});

let requests;
let parts;

class Part extends FakeElement {
    constructor(childNodes) {
        super();
        this.childNodes = childNodes;
    }

    replaceChildren(...nodes) {
        this.childNodes = nodes;
    }
}

const holds = (elements) => ({ getElementById: (id) => elements[id] ?? null });

beforeEach(() => {
    requests = [];
    parts = { 'p-example-stage': new Part(['before']), 'p-example-code': new Part(['old']) };
    globalThis.document = holds(parts);
    globalThis.location = { origin: ORIGIN };
    globalThis.FormData = class {
        *[Symbol.iterator]() {
            yield ['props[a]', '1'];
        }
    };
    globalThis.DOMParser = class {
        parseFromString(html) {
            return holds(html === 'empty' ? {} : { 'p-example-stage': { childNodes: [html] }, 'p-example-code': { childNodes: [`${html} code`] } });
        }
    };
    globalThis.fetch = (url, options) =>
        new Promise((resolve, reject) => {
            options.signal.addEventListener('abort', () => reject(new Error('AbortError')));
            requests.push({
                url,
                answer: (html, more = {}) =>
                    resolve({ ok: true, status: 200, url, headers: new Map([['Content-Type', 'text/html']]), text: async () => html, ...more }),
                fail: () => reject(new Error('offline')),
            });
        });
});

const playground = () => {
    const status = new FakeElement();
    const controller = stimulate(PlaygroundController, {
        element: Object.assign(new FakeElement(), { id: 'p' }),
        targets: { form: [{ action: `${ORIGIN}/try` }], status: [status] },
        values: { updated: 'Done', failed: 'Failed' },
    });
    const event = { prevented: 0, preventDefault: () => event.prevented++ };

    return { controller, status, event };
};

const stage = () => parts['p-example-stage'];

test('playground: a choice replaces the scene and the code, and says so', async () => {
    const { controller, status, event } = playground();
    status.textContent = 'Failed';
    const done = controller.update(event);
    assert.equal(event.prevented, 1);
    assert.equal(status.textContent, '');
    assert.equal(stage().getAttribute('aria-busy'), 'true');
    assert.equal(requests[0].url, `${ORIGIN}/try?props%5Ba%5D=1`);
    requests[0].answer('new');
    await done;
    assert.deepEqual(stage().childNodes, ['new']);
    assert.deepEqual(parts['p-example-code'].childNodes, ['new code']);
    assert.equal(stage().hasAttribute('aria-busy'), false);
    assert.equal(status.textContent, 'Done');
});

test('playground: a second choice takes the place of the first, which says nothing', async () => {
    const { controller, status, event } = playground();
    const first = controller.update(event);
    const second = controller.update(event);
    await first;
    assert.equal(status.textContent, '');
    assert.equal(stage().getAttribute('aria-busy'), 'true', 'the second is still on its way');
    requests[0].answer('late');
    requests[1].answer('last');
    await second;
    assert.deepEqual(stage().childNodes, ['last']);
    assert.equal(status.textContent, 'Done');
});

test('playground: each failure leaves the scene as it was and says so', async () => {
    for (const answer of [
        (request) => request.fail(),
        (request) => request.answer('x', { ok: false, status: 500 }),
        (request) => request.answer('x', { url: 'https://elsewhere.example/' }),
        (request) => request.answer('empty'),
    ]) {
        const { controller, status, event } = playground();
        const done = controller.update(event);
        answer(requests.at(-1));
        await done;
        assert.deepEqual(stage().childNodes, ['before']);
        assert.equal(stage().hasAttribute('aria-busy'), false);
        assert.equal(status.textContent, 'Failed');
    }
});

test('playground: taken out of the page, it drops its request', async () => {
    const { controller, status, event } = playground();
    const done = controller.update(event);
    controller.disconnect();
    await done;
    assert.equal(status.textContent, '');
});
