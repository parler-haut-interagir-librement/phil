import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';

import Autosave from '../../assets/src/autosave_controller.js';
import { storageKey } from '../../assets/src/lib/storage.js';
import { ENGLISH } from '../../assets/src/lib/ui.js';
import { FakeElement, FakeStorage, field, form } from './fakes.mjs';

const KEY = 'abcdefghijklmnopqrstuvwxyz012345';
const ID = 'phil--forms-autosave-bundle--autosave';
const realFetch = globalThis.fetch;

afterEach(() => {
    globalThis.fetch = realFetch;
});

function page(storage = new FakeStorage(), cookie = '') {
    const view = new FakeElement('window');
    Object.defineProperty(view, 'localStorage', { get: () => storage, configurable: true });

    return { cookie, location: { protocol: 'https:' }, defaultView: view, createElement: (tag) => new FakeElement(tag) };
}

function mount(fields, values = {}, doc = page()) {
    const element = form(fields);
    element.ownerDocument = doc;
    const controller = new Autosave(element, {
        keyValue: KEY,
        versionValue: 'v1',
        ttlValue: 3600,
        debounceValue: 800,
        serverDebounceValue: 5000,
        maxBytesValue: 4096,
        endpointValue: '',
        csrfValue: '',
        invalidValue: false,
        labelsValue: {},
        previousKeysValue: [],
        previousEndpointsValue: [],
        ...values,
    });
    controller.connect();

    return { controller, element, doc, part: (name) => element.querySelector(`[data-${ID}-target~="${name}"]`) };
}

function stored(storage) {
    return JSON.parse(storage.getItem(storageKey(KEY)));
}

function draft(fields, extra = {}) {
    return JSON.stringify({ v: 1, version: 'v1', savedAt: Date.now() - 1000, revision: null, fields, ...extra });
}

test('without a template, a status and a notice are added at the top of the form', () => {
    const { element, part } = mount([field('text', 'title')]);

    assert.equal(element.children[0].getAttribute('class'), 'phil-autosave');
    assert.equal(part('status').textContent, '');
    assert.equal(part('notice').hidden, true);
});

test('a template status is used as it is', () => {
    const status = new FakeElement('p', { [`data-${ID}-target`]: 'status' });
    const element = form([field('text', 'title')]);
    element.append(status);
    element.ownerDocument = page();
    new Autosave(element, { keyValue: KEY, versionValue: 'v1', ttlValue: 60, debounceValue: 800, serverDebounceValue: 5000, maxBytesValue: 4096, endpointValue: '', csrfValue: '', invalidValue: false, labelsValue: {}, previousKeysValue: [], previousEndpointsValue: [] }).connect();

    assert.equal(element.children.length, 2);
});

test('a change is saved once the typing stops, and at once on submit or when the page goes', () => {
    const storage = new FakeStorage();
    const doc = page(storage);
    const title = field('text', 'title', { value: 'Hello' });
    const pass = field('password', 'pass', { value: 'secret' });
    const { controller, element, part } = mount([title, pass], { labelsValue: { saved: 'Gardé.' } }, doc);

    element.emit('input');
    assert.equal(storage.getItem(storageKey(KEY)), null);
    assert.equal(controller.local.pending, true);
    element.emit('submit');
    assert.deepEqual(stored(storage).fields, { title: ['Hello'] });
    assert.equal(stored(storage).version, 'v1');
    assert.equal(stored(storage).revision, null);
    assert.equal(part('status').textContent, 'Gardé.');

    title.value = 'Bye';
    element.emit('change');
    doc.defaultView.emit('pagehide');
    assert.deepEqual(stored(storage).fields, { title: ['Bye'] });

    controller.disconnect();
    element.emit('input');
    assert.equal(controller.local.pending, false, 'no listener is left once disconnected');
});

test('a draft is restored with a notice, and discarding puts the shown values back', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Draft'] }) });
    const title = field('text', 'title', { value: 'Shown' });
    const { controller, part } = mount([title], {}, page(storage));

    assert.equal(title.value, 'Draft');
    assert.deepEqual(title.events, ['change']);
    assert.equal(part('notice').hidden, false);
    assert.equal(part('message').textContent, ENGLISH.restored);
    assert.equal(part('discard').hidden, false);
    assert.equal(part('useServer').hidden, true);
    assert.equal(part('status').textContent, ENGLISH.restored);
    assert.deepEqual(controller.dispatched, [['restored', { fields: { title: ['Draft'] } }]]);

    controller.discard();
    assert.equal(title.value, 'Shown');
    assert.equal(storage.getItem(storageKey(KEY)), null);
    assert.equal(part('notice').hidden, true);
    assert.equal(part('status').textContent, ENGLISH.discarded);
    assert.deepEqual(controller.dispatched.at(-1), ['discarded', null]);
});

test('a draft equal to the shown values says nothing; dismissing hides the notice', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Same'] }) });
    const same = mount([field('text', 'title', { value: 'Same' })], {}, page(storage));
    assert.equal(same.part('notice').hidden, true);

    storage.setItem(storageKey(KEY), draft({ title: ['Other'] }));
    const other = mount([field('text', 'title', { value: 'Shown' })], {}, page(storage));
    other.controller.dismiss();
    assert.equal(other.part('notice').hidden, true);
    other.controller.useServer();
    assert.equal(other.part('status').textContent, ENGLISH.restored, 'nothing to use without a newer draft');
});

test('after an invalid submission, the submitted values are kept, not overwritten by the draft', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Old draft'] }) });
    const title = field('text', 'title', { value: 'Submitted' });
    const { part } = mount([title], { invalidValue: true }, page(storage));

    assert.equal(title.value, 'Submitted');
    assert.deepEqual(stored(storage).fields, { title: ['Submitted'] });
    assert.equal(part('notice').hidden, true);
});

test('the drafts of sent forms are forgotten before anything is restored', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Draft'] }) });
    const title = field('text', 'title', { value: '' });
    mount([title], {}, page(storage, `phil_forms_autosave_done=${KEY}`));

    assert.equal(title.value, '');
    assert.equal(storage.getItem(storageKey(KEY)), null);
});

test('a browser that refuses storage is told, and a draft too large is not kept', () => {
    const refused = page();
    Object.defineProperty(refused.defaultView, 'localStorage', {
        get: () => {
            throw new Error('SecurityError');
        },
    });
    assert.equal(mount([field('text', 'title')], {}, refused).part('status').textContent, ENGLISH.unavailable);

    const storage = new FakeStorage();
    const { controller, part } = mount([field('text', 'title', { value: 'x'.repeat(200) })], { maxBytesValue: 100 }, page(storage));
    controller.save();
    assert.equal(part('status').textContent, ENGLISH.tooLarge);
    assert.equal(storage.entries.size, 0);
});

test('a form grown too large keeps the draft saved before, says so, and gives it back', () => {
    const storage = new FakeStorage();
    const title = field('text', 'title', { value: '' });
    const { controller, part } = mount([title], { maxBytesValue: 200 }, page(storage));
    title.value = 'Short';
    controller.save();
    title.value = 'x'.repeat(200);
    controller.save();

    assert.equal(part('status').textContent, ENGLISH.tooLargeKept);
    assert.deepEqual(stored(storage).fields, { title: ['Short'] });

    const reopened = field('text', 'title', { value: '' });
    mount([reopened], { maxBytesValue: 200 }, page(storage));
    assert.equal(reopened.value, 'Short');
});

function serverAnswering(...answers) {
    const calls = [];
    globalThis.fetch = async (url, init) => {
        calls.push([url, init.method, init.body ?? null]);
        const [status, body] = answers.shift() ?? [500, null];

        return { status, json: async () => body };
    };

    return calls;
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

test('with the server store, a draft is restored from the server when the browser has none', async () => {
    const calls = serverAnswering([200, { revision: 3, version: 'v1', fields: { title: ['From afar'] } }]);
    const title = field('text', 'title', { value: '' });
    const { controller } = mount([title], { endpointValue: '/d/k', csrfValue: 'csrf' });
    await settle();

    assert.deepEqual(calls, [['/d/k', 'GET', null]]);
    assert.equal(title.value, 'From afar');
    assert.equal(controller.revision, 3);
    controller.disconnect();
});

test('a server draft of another structure, or none, is ignored; an equal one gives its revision', async () => {
    serverAnswering([200, { revision: 3, version: 'v0', fields: { title: ['Old'] } }]);
    const title = field('text', 'title', { value: '' });
    const first = mount([title], { endpointValue: '/d/k' });
    await settle();
    assert.equal(title.value, '');
    assert.equal(first.part('notice').hidden, true);
    assert.equal(first.controller.revision, 3, 'the next save replaces it');

    serverAnswering([200, { revision: 5, version: 'v1', fields: { title: [''] } }]);
    const second = mount([title], { endpointValue: '/d/k' });
    await settle();
    assert.equal(second.controller.revision, 5);
    assert.equal(second.part('notice').hidden, true);
    first.controller.disconnect();
    second.controller.disconnect();
});

test('a newer server draft than the browser read is told as a conflict, and can be used or set aside', async () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Here'] }, { revision: 2 }) });
    serverAnswering([200, { revision: 4, version: 'v1', fields: { title: ['There'] } }]);
    const title = field('text', 'title', { value: '' });
    const { controller, part } = mount([title], { endpointValue: '/d/k' }, page(storage));
    await settle();

    assert.equal(title.value, 'Here');
    assert.equal(part('message').textContent, ENGLISH.conflict);
    assert.equal(part('useServer').hidden, false);
    assert.equal(part('discard').hidden, true);
    controller.useServer();
    assert.equal(title.value, 'There');
    assert.equal(controller.revision, 4);
    assert.equal(stored(storage).revision, 4);
    assert.equal(part('notice').hidden, true);
    controller.disconnect();

    storage.setItem(storageKey(KEY), draft({ title: ['Mine'] }, { revision: 2 }));
    serverAnswering([200, { revision: 6, version: 'v1', fields: { title: ['Theirs'] } }]);
    const kept = mount([field('text', 'title', { value: '' })], { endpointValue: '/d/k' }, page(storage));
    await settle();
    kept.controller.dismiss();
    assert.equal(kept.controller.revision, 6);
    assert.equal(kept.controller.conflict, null);
    assert.deepEqual(stored(storage).fields, { title: ['Mine'] });
    kept.controller.disconnect();
});

test('a save is pushed to the server by revision; a conflict reads the server again', async () => {
    const storage = new FakeStorage();
    const calls = serverAnswering([204, null], [200, { revision: 1 }], [409, { revision: 3 }], [200, { revision: 3, version: 'v1', fields: { title: ['Else'] } }], [413, null], [500, null]);
    const title = field('text', 'title', { value: 'Mine' });
    const { controller, part } = mount([title], { endpointValue: '/d/k', csrfValue: 'csrf' }, page(storage));
    await settle();

    controller.save();
    assert.equal(controller.remote.pending, true);
    controller.remote.cancel();
    await controller.push();
    assert.deepEqual(calls[1].slice(0, 2), ['/d/k', 'PUT']);
    const { save, ...body } = JSON.parse(calls[1][2]);
    assert.deepEqual(body, { revision: null, version: 'v1', fields: { title: ['Mine'] } });
    assert.match(save, /^[A-Za-z0-9_-]{24}$/);
    assert.equal(controller.revision, 1);
    assert.equal(stored(storage).revision, 1);
    assert.equal(part('status').textContent, ENGLISH.savedServer);
    assert.equal(controller.remote.pending, false);

    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.conflict);

    await controller.push();
    assert.equal(part('status').textContent, ENGLISH.tooLargeServer);
    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.conflict, 'a failure does not hide the choice to make');
    assert.equal(controller.unsent, true);
    controller.disconnect();
});

test('discarding also discards the server draft', async () => {
    const calls = serverAnswering([204, null], [204, null]);
    const { controller } = mount([field('text', 'title', { value: '' })], { endpointValue: '/d/k' });
    await settle();
    controller.discard();
    await settle();

    assert.deepEqual(calls.map((call) => call[1]), ['GET', 'DELETE']);
    controller.disconnect();
});

function heldFetch() {
    const calls = [];
    globalThis.fetch = (url, init) =>
        new Promise((resolve) => {
            calls.push({ method: init.method, answer: (status, body = null) => resolve({ status, json: async () => body }) });
        });

    return calls;
}

test('what is typed while the server draft is read is not replaced by it', async () => {
    const calls = heldFetch();
    const storage = new FakeStorage();
    const title = field('text', 'title', { value: '' });
    const { controller, element, part } = mount([title], { endpointValue: '/d/k' }, page(storage));
    title.value = 'Typed meanwhile';
    element.emit('input');
    calls[0].answer(200, { revision: 3, version: 'v1', fields: { title: ['Old'] } });
    await settle();

    assert.equal(title.value, 'Typed meanwhile');
    assert.equal(part('message').textContent, ENGLISH.conflict);
    assert.equal(part('useServer').hidden, false);
    controller.flush();
    assert.deepEqual(stored(storage).fields, { title: ['Typed meanwhile'] });
    controller.useServer();
    assert.equal(title.value, 'Old', 'the older draft can still be used');
    controller.disconnect();
});

test('a draft is told as discarded only once the server deleted it, and can be tried again', async () => {
    const calls = heldFetch();
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Draft'] }, { revision: 2 }) });
    const title = field('text', 'title', { value: 'Shown' });
    const { controller, part } = mount([title], { endpointValue: '/d/k' }, page(storage));
    calls[0].answer(200, { revision: 2, version: 'v1', fields: { title: ['Draft'] } });
    await settle();

    controller.discard();
    controller.discard();
    await settle();
    assert.deepEqual(calls.map((call) => call.method), ['GET', 'DELETE'], 'one deletion at a time');
    assert.notEqual(part('status').textContent, ENGLISH.discarded);
    calls[1].answer(500);
    await settle();
    assert.equal(part('status').textContent, ENGLISH.discardFailed);
    assert.equal(part('message').textContent, ENGLISH.discardFailed);
    assert.equal(part('notice').hidden, false);
    assert.equal(part('discard').hidden, false);
    assert.equal(controller.revision, 2, 'the draft of the server is still the one read');
    assert.equal(controller.dispatched.some(([name]) => 'discarded' === name), false);

    controller.discard();
    await settle();
    calls[2].answer(204);
    await settle();
    assert.equal(part('status').textContent, ENGLISH.discarded);
    assert.equal(part('notice').hidden, true);
    assert.equal(controller.revision, null);
    assert.deepEqual(controller.dispatched.at(-1), ['discarded', null]);
    assert.equal(controller.local.pending, false, 'the values put back are not saved as a new draft');
    controller.disconnect();
});

test('a draft the browser refuses to remove is not told as discarded', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Draft'] }) });
    storage.removeItem = () => {
        throw new Error('SecurityError');
    };
    const { controller, part } = mount([field('text', 'title', { value: 'Shown' })], {}, page(storage));
    controller.discard();

    assert.equal(part('status').textContent, ENGLISH.discardFailed);
    assert.equal(part('notice').hidden, false);
});

test('a save on its way is waited for before the deletion, and does not bring the draft back', async () => {
    const calls = heldFetch();
    const storage = new FakeStorage();
    const title = field('text', 'title', { value: 'Mine' });
    const { controller, part } = mount([title], { endpointValue: '/d/k' }, page(storage));
    calls[0].answer(204);
    await settle();

    const pushed = controller.push();
    controller.discard();
    await controller.push();
    assert.equal(controller.remote.pending, true, 'nothing is sent while the draft is discarded');
    controller.remote.cancel();
    await settle();
    assert.deepEqual(calls.map((call) => call.method), ['GET', 'PUT']);
    calls[1].answer(200, { revision: 1 });
    await pushed;
    await settle();
    assert.equal(calls[2].method, 'DELETE');
    calls[2].answer(204);
    await settle();
    assert.equal(storage.getItem(storageKey(KEY)), null);
    assert.equal(part('status').textContent, ENGLISH.discarded);
    controller.disconnect();
});

test('a server draft read before a discard is not put back after it', async () => {
    const calls = heldFetch();
    const title = field('text', 'title', { value: '' });
    const { controller, part } = mount([title], { endpointValue: '/d/k' });
    controller.discard();
    await settle();
    calls[1].answer(204);
    await settle();
    calls[0].answer(200, { revision: 1, version: 'v1', fields: { title: ['Old'] } });
    await settle();

    assert.equal(title.value, '');
    assert.equal(part('notice').hidden, true);
    controller.disconnect();
});

test('what is typed during a save is not told as saved on the server', async () => {
    const calls = heldFetch();
    const title = field('text', 'title', { value: 'One' });
    const { controller, part } = mount([title], { endpointValue: '/d/k' });
    calls[0].answer(204);
    await settle();
    const pushed = controller.push();
    title.value = 'Two';
    calls[1].answer(200, { revision: 1 });
    await pushed;

    assert.notEqual(part('status').textContent, ENGLISH.savedServer);
    assert.equal(controller.revision, 1);
    controller.disconnect();
});

test('sending the form tells the revision held, and drops the save waiting for the server', async () => {
    const calls = serverAnswering([200, { revision: 4, version: 'v1', fields: { title: ['Mine'] } }]);
    const storage = new FakeStorage();
    const doc = page(storage);
    const title = field('text', 'title', { value: 'Mine' });
    const { controller, element } = mount([title], { endpointValue: '/d/k' }, doc);
    await settle();
    title.value = 'Mine, longer';
    element.emit('input');
    element.emit('submit');

    assert.deepEqual(stored(storage).fields, { title: ['Mine, longer'] });
    assert.equal(controller.remote.pending, false);
    assert.equal(doc.cookie, `phil_forms_autosave_sent_${KEY}=4; path=/; max-age=60; samesite=lax; secure`);
    assert.equal(calls.length, 1);
    controller.disconnect();

    const local = page();
    mount([field('text', 'title')], {}, local).element.emit('submit');
    assert.equal(local.cookie, '', 'without the server store, nothing to tell');
});

test('a form back from an invalid submission keeps the revision it was sent with, not that of another tab', async () => {
    for (const [title, revision, conflict] of [['Sent', 4, false], ['Other tab', null, true]]) {
        const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: [title] }, { revision: 4 }) });
        serverAnswering([200, { revision: 4, version: 'v1', fields: { title: ['Older'] } }]);
        const { controller, part } = mount([field('text', 'title', { value: 'Sent' })], { endpointValue: '/d/k', invalidValue: true }, page(storage));
        await settle();

        assert.equal(controller.revision, revision, title);
        assert.equal(part('notice').hidden, !conflict, title);
        controller.disconnect();
    }
});

async function served(fields, answers, values = {}, doc = page()) {
    const calls = serverAnswering(...answers);
    const mounted = mount(fields, { endpointValue: '/d/k', ...values }, doc);
    await settle();

    return { calls, ...mounted, shown: (name) => !mounted.part(name).hidden };
}

test('a save the server did not keep is told, with where the text is and when it was last kept, and can be tried again', async () => {
    const storage = new FakeStorage();
    const doc = page(storage);
    doc.documentElement = { lang: 'fr' };
    const title = field('text', 'title', { value: 'Mine' });
    const { controller, part, shown, calls } = await served([title], [[204, null], [500, null], [200, { revision: 8 }], [500, null], [500, null], [200, { revision: 9 }]], {}, doc);

    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.failed);
    assert.equal(part('status').textContent, ENGLISH.failed);
    assert.deepEqual(['notice', 'retry', 'discard', 'dismiss', 'useServer'].map(shown), [true, true, false, false, false]);
    assert.deepEqual(stored(storage).fields, { title: ['Mine'] }, 'what the text says is true');

    controller.remote.schedule();
    await controller.retry();
    assert.equal(controller.remote.pending, false);
    assert.equal(shown('notice'), false);
    assert.equal(part('status').textContent, ENGLISH.savedServer);

    controller.lastSaved = new Date(2020, 0, 2, 9, 5).getTime();
    await controller.push();
    const text = part('message').textContent;
    assert.match(text, /^Not saved on the server\. Your text stays in this browser\. Last saved on the server: .*2020.*09:05\.$/);
    part('status').textContent = '';
    await controller.push();
    assert.equal(part('status').textContent, '', 'the same failure is not read aloud twice');

    doc.defaultView.emit('online');
    await settle();
    assert.equal(controller.revision, 9);
    assert.equal(controller.unsent, false);
    doc.defaultView.emit('online');
    await settle();
    assert.equal(calls.length, 6, 'nothing is left to send');
    controller.disconnect();
});

test('a server that refuses the session, and a text kept nowhere, are told', async () => {
    const storage = new FakeStorage();
    const { controller, part, shown } = await served([field('text', 'title', { value: 'Mine' })], [[204, null], [403, null], [403, null], [500, null], [413, null]], {}, page(storage));

    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.refused);
    assert.equal(shown('retry'), true);

    storage.setItem = () => {
        throw new Error('QuotaExceededError');
    };
    await controller.push();
    assert.equal(part('message').textContent, `${ENGLISH.refused} ${ENGLISH.failedUnkept}`);
    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.failedUnkept);
    await controller.push();
    assert.equal(part('status').textContent, ENGLISH.tooLarge, 'too large for the server, and not kept here either');
    assert.equal(shown('notice'), false);
    controller.disconnect();
});

test('a failure leaves the choice of a restored draft, shown again once the server keeps the draft', async () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Draft'] }) });
    const { controller, part, shown } = await served([field('text', 'title')], [[204, null], [500, null], [200, { revision: 1 }]], {}, page(storage));

    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.failed);
    assert.deepEqual(['retry', 'discard', 'dismiss'].map(shown), [true, true, true]);
    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.restored);
    assert.deepEqual(['notice', 'retry', 'discard', 'dismiss'].map(shown), [true, false, true, true]);
    controller.dismiss();
    assert.equal(controller.restored, false);
    controller.disconnect();
});

test('a notice from before the button to try again receives it', () => {
    const element = form([field('text', 'title')]);
    const status = new FakeElement('p', { [`data-${ID}-target`]: 'status' });
    const notice = new FakeElement('div', { [`data-${ID}-target`]: 'notice' });
    element.append(status, notice);
    element.ownerDocument = page();
    new Autosave(element, { keyValue: KEY, versionValue: 'v1', ttlValue: 60, debounceValue: 800, serverDebounceValue: 5000, maxBytesValue: 4096, endpointValue: '', csrfValue: '', invalidValue: false, labelsValue: { retry: 'Encore' }, previousKeysValue: [], previousEndpointsValue: [] }).connect();

    const [button] = notice.children;
    assert.deepEqual([button.textContent, button.hidden, button.getAttribute('data-action')], ['Encore', true, `${ID}#retry`]);
});

test('after a conflict, a draft that cannot be read is told, and one that is gone is replaced', async () => {
    const { controller, part, shown } = await served([field('text', 'title', { value: 'Mine' })], [[204, null], [409, { revision: 3 }], [500, null], [409, { revision: 3 }], [204, null], [200, { revision: 12 }]]);

    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.failed);
    assert.equal(shown('retry'), true);

    controller.revision = 2;
    await controller.retry();
    assert.equal(controller.revision, null);
    assert.equal(controller.remote.pending, true);
    await controller.retry();
    assert.equal(controller.revision, 12);
    assert.equal(shown('notice'), false);
    controller.disconnect();
});

test('after a conflict with another version of the form, the text can only replace the draft', async () => {
    const title = field('text', 'title', { value: 'Mine' });
    const { controller, part, shown } = await served([title], [[204, null], [409, { revision: 3 }], [200, { revision: 3, version: 'v0', fields: { title: ['Old'] } }]]);

    await controller.push();
    assert.equal(part('message').textContent, ENGLISH.otherVersion);
    assert.deepEqual(['useServer', 'discard', 'dismiss', 'retry'].map(shown), [false, false, true, false]);
    controller.useServer();
    assert.equal(title.value, 'Mine');
    controller.dismiss();
    assert.equal(controller.revision, 3);
    assert.equal(controller.conflict, null);
    controller.disconnect();
});

test('one save is on its way at a time', async () => {
    const calls = heldFetch();
    const { controller } = mount([field('text', 'title', { value: 'Mine' })], { endpointValue: '/d/k' });
    calls[0].answer(204);
    await settle();
    const pushed = controller.push();
    await controller.push();
    assert.equal(calls.length, 2);
    assert.equal(controller.remote.pending, true);
    controller.remote.cancel();
    calls[1].answer(200, { revision: 1 });
    await pushed;
    controller.disconnect();
});

test('a save whose answer was lost is recognized as this page’s own', async () => {
    const title = field('text', 'title', { value: 'One' });
    const { controller, calls, shown } = await served([title], [[204, null], [500, null], [500, null], [409, { revision: 5 }]]);
    await controller.push();
    title.value = 'Two';
    await controller.push();
    const names = calls.slice(1).map((call) => JSON.parse(call[2]).save);
    assert.equal(names[0], names[1], 'whichever of the two was kept');

    title.value = 'Three';
    const answered = globalThis.fetch;
    globalThis.fetch = async (url, init) => ('GET' === init.method ? { status: 200, json: async () => ({ revision: 5, version: 'v1', fields: { title: ['One'] }, save: names[0] }) } : answered(url, init));
    await controller.push();

    assert.equal(controller.conflict, null);
    assert.equal(controller.revision, 5);
    assert.equal(controller.unanswered, null);
    assert.equal(controller.remote.pending, true, 'what was typed since is sent');
    assert.equal(shown('notice'), false);
    controller.disconnect();
});

test('sending the form names the save it has no answer to', async () => {
    const calls = heldFetch();
    const doc = page();
    const { controller, element } = mount([field('text', 'title', { value: 'Mine' })], { endpointValue: '/d/k' }, doc);
    calls[0].answer(204);
    await settle();
    const pushed = controller.push();
    const name = controller.unanswered;
    element.emit('submit');
    assert.equal(doc.cookie, `phil_forms_autosave_sent_${KEY}=0.${name}; path=/; max-age=60; samesite=lax; secure`);

    calls[1].answer(200, { revision: 6 });
    await pushed;
    element.emit('submit');
    assert.equal(doc.cookie, `phil_forms_autosave_sent_${KEY}=6; path=/; max-age=60; samesite=lax; secure`);
    controller.disconnect();
});

test('the event of a restored draft holds only fields the form keeps, with its values', () => {
    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Draft'], gone: ['secret'], pass: ['secret'] }) });
    const { controller } = mount([field('text', 'title'), field('password', 'pass'), field('text', 'added')], {}, page(storage));

    assert.deepEqual(controller.dispatched, [['restored', { fields: { title: ['Draft'] } }]]);
});

const OLD = 'old-key-under-the-replaced-secret';
const REPLACED = { previousKeysValue: [OLD], previousEndpointsValue: ['/d/old'] };

test('after a change of secret, the draft of this browser and its server copy move to the current key', async () => {
    const storage = new FakeStorage({ [storageKey(OLD)]: draft({ title: ['Kept'] }, { revision: 7 }) });
    const doc = page(storage);
    const title = field('text', 'title');
    const { controller, calls, element, shown, part } = await served([title], [[204, null], [200, { revision: 7, version: 'v1', fields: { title: ['Before'] } }], [200, { revision: 30 }], [204, null]], REPLACED, doc);

    assert.equal(title.value, 'Kept');
    assert.equal(part('message').textContent, ENGLISH.restored, 'no conflict with the copy this draft came from');
    assert.equal(storage.getItem(storageKey(OLD)), null);
    assert.equal(controller.remote.pending, true);

    const told = [];
    Object.defineProperty(doc, 'cookie', { get: () => '', set: (value) => told.push(value) });
    element.emit('submit');
    assert.equal(told.at(-1), `phil_forms_autosave_sent_${OLD}=7; path=/; max-age=60; samesite=lax; secure`);

    await controller.push();
    await settle();
    assert.deepEqual(calls.map((call) => call.slice(0, 2)), [['/d/k', 'GET'], ['/d/old', 'GET'], ['/d/k', 'PUT'], ['/d/old', 'DELETE']]);
    assert.equal(controller.revision, 30);
    assert.equal(shown('notice'), true);
    controller.disconnect();
});

test('after a change of secret, the server draft of another device is restored, or told as a conflict', async () => {
    const afar = [200, { revision: 7, version: 'v1', fields: { title: ['Afar'] } }];
    const title = field('text', 'title');
    const restored = await served([title], [[204, null], afar], REPLACED);
    assert.equal(title.value, 'Afar');
    assert.equal(restored.controller.revision, null);
    assert.equal(restored.controller.superseding, true);
    restored.controller.disconnect();

    const storage = new FakeStorage({ [storageKey(KEY)]: draft({ title: ['Here'] }) });
    const { controller, calls, part } = await served([field('text', 'title')], [[204, null], afar, [200, { revision: 2 }], [204, null], [204, null]], REPLACED, page(storage));
    assert.equal(part('message').textContent, ENGLISH.conflict);
    await controller.push();
    await settle();
    assert.equal(calls.length, 3, 'the other device’s draft is not deleted before the choice');
    controller.dismiss();
    assert.equal(controller.superseding, true);
    await controller.discard();
    assert.deepEqual(calls.slice(3).map((call) => call.slice(0, 2)), [['/d/k', 'DELETE'], ['/d/old', 'DELETE']]);
    controller.disconnect();
});

test('a conflict is over once the text is that of the server', async () => {
    const theirs = [200, { revision: 4, version: 'v1', fields: { title: ['Theirs'] } }];
    const title = field('text', 'title', { value: 'Mine' });
    const { controller, shown } = await served([title], [[204, null], [409, { revision: 4 }], theirs, [409, { revision: 4 }], theirs]);
    await controller.push();
    assert.equal(shown('notice'), true);
    title.value = 'Theirs';
    await controller.push();

    assert.equal(controller.revision, 4);
    assert.equal(controller.conflict, null);
    assert.equal(shown('notice'), false);
    controller.disconnect();
});
