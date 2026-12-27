// The desk controller on a page of fake DOM nodes, under Node's test runner, Stimulus resolved to a stub by
// `register.mjs`: `node --import ./tests/js/register.mjs --test 'tests/js/*.test.mjs'`. The endpoints answer through a
// fetch of the test, the network goes down and comes back through `navigator.onLine`, and the device keeps what it
// needs in the fake IndexedDB of `support/`.
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { afterEach, beforeEach, test } from 'node:test';

import CheckinDeskController from '../../assets/src/checkin_desk_controller.js';
import { fakeIndexedDB, MemoryStorage } from './support/fake-indexeddb.mjs';

const key = Buffer.from('0123456789abcdef0123456789abcdef');
const print = (code) => createHmac('sha256', key).update(code).digest('hex');
const now = () => Math.floor(Date.now() / 1000);
const manifest = () => ({
    format: 1,
    checkpoint: 'hall',
    device: 'door-1',
    issuedAt: now() - 10,
    expiresAt: now() + 3600,
    key: key.toString('base64url'),
    policy: { earlySeconds: 0, antiPassback: true },
    credentials: [[print('CODE-1'), 'T-1', 'Élise', null, null, 1, 0, false, false]],
});
const urls = { scan: '/_checkin/scan', manifest: '/_checkin/manifest', sync: '/_checkin/sync' };

let online;
let requests;
let answers;

beforeEach(() => {
    online = true;
    requests = [];
    answers = {};
    Object.defineProperty(globalThis.navigator, 'onLine', { get: () => online, configurable: true });
    globalThis.fetch = async (url, init) => {
        const path = url.split('?')[0];
        requests.push([init.method, url, init.body ? JSON.parse(init.body) : null, init.headers]);
        const answer = answers[path] ?? { status: 404, body: { error: 'disabled' } };

        if (answer instanceof Error) {
            throw answer;
        }

        return { status: answer.status, json: async () => answer.body };
    };
});

afterEach(() => {
    delete globalThis.navigator.onLine;
    delete globalThis.fetch;
});

/** A window, its document and the form of the desk, with the targets the test asks for. */
function page({ indexedDB = fakeIndexedDB(), localStorage = new MemoryStorage(), lang = 'en' } = {}) {
    const window = new EventTarget();
    window.indexedDB = indexedDB;
    window.localStorage = localStorage;
    const element = new EventTarget();
    element.dataset = {};
    element.ownerDocument = { defaultView: window, documentElement: { lang }, cookie: '' };
    globalThis.document = element.ownerDocument;

    return { window, element };
}

async function desk(config, { targets = {}, ...options } = {}) {
    const { window, element } = options.page ?? page(options);
    const controller = new CheckinDeskController();
    controller.element = element;
    controller.configValue = config;
    const code = targets.code ?? { value: '', focused: 0, focus: () => (code.focused += 1) };
    const result = { textContent: '' };
    const state = { textContent: '' };
    Object.assign(controller, {
        hasCodeTarget: false !== targets.code,
        codeTarget: code,
        hasDirectionTarget: undefined !== targets.direction,
        directionTarget: targets.direction,
        hasResultTarget: false !== targets.result,
        resultTarget: result,
        hasStateTarget: false !== targets.state,
        stateTarget: state,
        hasUnrecordedTarget: undefined !== targets.unrecorded,
        unrecordedTarget: targets.unrecorded,
        hasToConfirmTarget: undefined !== targets.toConfirm,
        toConfirmTarget: targets.toConfirm,
        hasConfirmTarget: undefined !== targets.confirm,
        confirmTarget: targets.confirm,
    });
    controller.connect();
    await controller.ready;

    return { controller, window, element, code, result, state };
}

/** Waits until a condition holds, two seconds at most. */
async function until(condition) {
    for (let waited = 0; !condition(); waited += 5) {
        assert.ok(waited < 2000, 'the condition never held');
        await new Promise((resolve) => setTimeout(resolve, 5));
    }
}

const offlineConfig = { checkpoint: 'hall', offline: true, urls, csrfCookie: 'csrf-token', device: 'door-1' };

test('a code typed is sent, trimmed, and its outcome announced and dispatched', async (t) => {
    answers['/_checkin/scan'] = {
        status: 200,
        body: { outcome: 'admitted', credential: { id: 'T-1', label: 'Élise' }, attendance: { entries: 1 } },
    };
    const { controller, element, code, result, state } = await desk({ checkpoint: 'hall', urls, device: 'door-1' });
    t.after(() => controller.disconnect());
    code.value = '  CODE-1  ';
    let prevented = 0;

    controller.submit({ preventDefault: () => (prevented += 1) });
    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.equal(prevented, 1);
    assert.equal(code.value, '');
    assert.equal(code.focused, 1);
    const [method, url, body, headers] = requests.at(-1);
    assert.deepEqual([method, url], ['POST', '/_checkin/scan']);
    assert.equal(body.code, 'CODE-1');
    assert.equal(body.checkpoint, 'hall');
    assert.equal(body.device, 'door-1');
    assert.equal(body.direction, 'in');
    assert.match(body.id, /^[0-9a-f]{32}$/);
    assert.equal(headers['X-Phil-Checkin'], '1');
    assert.equal(result.textContent, 'Admitted — Élise');
    assert.equal(element.dataset.outcome, 'admitted');
    assert.equal(state.textContent, 'Online');
    assert.deepEqual(controller.dispatched.at(-1), [
        'checked',
        { outcome: 'admitted', offline: false, kept: true, credential: { id: 'T-1', label: 'Élise' }, toConfirm: false },
    ]);
});

test('a reader hands its code over by an event, and the direction is read from its field', async (t) => {
    answers['/_checkin/scan'] = { status: 200, body: { outcome: 'checked_out', credential: null } };
    const { controller, element, result } = await desk(
        { checkpoint: 'hall', urls },
        { targets: { direction: { value: 'out' } } },
    );
    t.after(() => controller.disconnect());

    element.dispatchEvent(new CustomEvent('phil-checkin:code', { detail: { code: 'CODE-1' } }));
    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.equal(requests.at(-1)[2].direction, 'out');
    assert.equal(result.textContent, 'Checked out');
});

test('an empty code is not sent and a missing field submits nothing', async (t) => {
    const { controller } = await desk({ checkpoint: 'hall', urls }, { targets: { code: false } });
    t.after(() => controller.disconnect());
    let prevented = 0;

    controller.submit({ preventDefault: () => (prevented += 1) });
    await controller.check('');

    assert.equal(prevented, 1);
    assert.deepEqual(requests, []);
});

test('a busy server asks to scan again, a refusal without outcome is a refusal', async (t) => {
    const { controller, result } = await desk({ checkpoint: 'hall', urls });
    t.after(() => controller.disconnect());

    answers['/_checkin/scan'] = { status: 503, body: { error: 'busy' } };
    await controller.check('CODE-1');
    assert.equal(result.textContent, 'Busy, scan again');

    answers['/_checkin/scan'] = { status: 403, body: { error: 'forbidden' } };
    await controller.check('CODE-1');
    assert.equal(result.textContent, 'The scan was refused');
});

test('a server in error or a network that fails falls back to offline, and without a manifest says so', async (t) => {
    const { controller, result } = await desk({ checkpoint: 'hall', urls });
    t.after(() => controller.disconnect());

    answers['/_checkin/scan'] = { status: 500, body: {} };
    await controller.check('CODE-1');
    assert.equal(result.textContent, 'Offline, and no list of credentials on this device — (decided offline)');

    answers['/_checkin/scan'] = new TypeError('Failed to fetch');
    await controller.check('CODE-1');
    assert.equal(controller.dispatched.at(-1)[1].outcome, 'offlineNoManifest');

    const { controller: bare, result: bareResult } = await desk({ checkpoint: 'hall' });
    t.after(() => bare.disconnect());
    await bare.check('CODE-1');
    assert.equal(bareResult.textContent, 'Offline, and no list of credentials on this device — (decided offline)');
});

test('offline, a code is decided from the manifest kept in IndexedDB, journaled, and synchronised once back', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const shared = page();
    const { controller, element, result, state } = await desk(offlineConfig, { page: shared });
    t.after(() => controller.disconnect());

    assert.equal(element.dataset.store, 'indexeddb');
    assert.ok(shared.window.indexedDB.values.has('phil-checkin:hall:manifest'));
    assert.deepEqual(requests.at(-1).slice(0, 2), ['GET', '/_checkin/manifest?checkpoint=hall&device=door-1']);

    online = false;
    await controller.check('CODE-1');
    assert.equal(result.textContent, 'Admitted — Élise — (decided offline)');
    assert.equal(element.dataset.pending, '1');
    assert.equal(state.textContent, 'Offline · 1 scan to send');

    await controller.check('CODE-1');
    assert.equal(element.dataset.outcome, 'already_admitted');
    await controller.check('NOPE');
    assert.equal(result.textContent, 'Unknown code — (decided offline)');
    assert.equal(element.dataset.pending, '2');

    // A page opened again on the same device finds the manifest, the attendance and the journal.
    const again = await desk(offlineConfig, { page: page({ indexedDB: shared.window.indexedDB }) });
    t.after(() => again.controller.disconnect());
    assert.equal(again.element.dataset.pending, '2');
    await again.controller.check('CODE-1');
    assert.equal(again.element.dataset.outcome, 'already_admitted');

    online = true;
    answers['/_checkin/sync'] = { status: 200, body: { scans: [] } };
    const journal = await again.controller.journal.all();
    answers['/_checkin/sync'].body.scans = journal.map((scan) => ({ id: scan.id, status: 'recorded' }));
    const synced = { ...manifest(), credentials: [[print('CODE-1'), 'T-1', 'Élise', null, null, 1, 1, true, false]] };
    answers['/_checkin/manifest'] = { status: 200, body: synced };
    again.window.dispatchEvent(new Event('online'));
    await until(() => '0' === again.element.dataset.pending && 'Online' === again.state.textContent);

    const sync = requests.find(([method, url]) => 'POST' === method && '/_checkin/sync' === url);
    assert.deepEqual(
        sync[2].scans.map((scan) => [scan.credential, scan.direction, scan.outcome]),
        [
            ['T-1', 'in', 'admitted'],
            ['T-1', 'in', 'already_admitted'],
            ['T-1', 'in', 'already_admitted'],
        ],
    );
    assert.equal(sync[2].device, 'door-1');
    assert.equal(again.element.dataset.pending, '0');
    assert.equal(again.state.textContent, 'Online');
    assert.equal(again.controller.manifest.entry(print('CODE-1')).entries, 1);
});

/** Answers the synchronisation as the server does: a batch over the limit is refused whole. */
function synchronise(limit, status = () => 'recorded') {
    const { fetch } = globalThis;
    globalThis.fetch = async (url, init) => {
        if ('/_checkin/sync' === url) {
            const { scans } = JSON.parse(init.body);
            answers[url] =
                scans.length > limit
                    ? { status: 400, body: { error: 'invalid' } }
                    : { status: 200, body: { scans: scans.map((scan) => ({ id: scan.id, status: status(scan) })) } };
        }

        return fetch(url, init);
    };
}

const batches = () => requests.filter(([, url]) => '/_checkin/sync' === url).map(([, , body]) => body.scans.length);

/** Opens a desk whose journal already holds scans, the network still down. */
async function deskWithJournal(ids, config = {}, options = {}) {
    online = false;
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const opened = await desk({ ...offlineConfig, ...config }, options);
    await opened.controller.store.set(
        'phil-checkin:hall:journal',
        ids.map((id) => ({ id, credential: 'T-1', direction: 'in', outcome: 'admitted', scannedAt: now() })),
    );
    online = true;

    return opened;
}

const ids = (count) => Array.from({ length: count }, (_, index) => `scan-${index}`);

test('a journal longer than the limit of the server leaves in several batches', async (t) => {
    const { controller, element } = await deskWithJournal(ids(51), { batchLimit: 50 });
    t.after(() => controller.disconnect());
    synchronise(50);

    await controller.refresh();
    assert.equal(element.dataset.pending, '1');
    await controller.refresh();

    assert.equal(element.dataset.pending, '0');
    assert.deepEqual(batches(), [50, 1]);
});

test('a batch holds 500 scans at most, whatever the configuration says', async (t) => {
    for (const batchLimit of [undefined, null, 0, -1, 2.5, '50', 501]) {
        requests = [];
        const { controller } = await deskWithJournal(ids(501), { batchLimit });
        t.after(() => controller.disconnect());

        await controller.refresh();

        assert.deepEqual(batches(), [500], String(batchLimit));
    }
});

test('the scans the server did not record are counted, shown and dispatched without naming anyone', async (t) => {
    const { controller, element, state } = await deskWithJournal(['a', 'b', 'c', 'd', 'e']);
    t.after(() => controller.disconnect());
    const statuses = { a: 'recorded', b: 'rejected', c: 'collision', d: 'conflict', e: 'duplicate' };
    synchronise(500, (scan) => statuses[scan.id] ?? 'rejected');

    // Two refreshes at once send the same batch: each scan is counted once.
    await Promise.all([controller.refresh(), controller.refresh()]);

    assert.equal(state.textContent, 'Online · 2 offline scans not recorded by the server');
    assert.equal(element.dataset.unrecorded, '2');
    assert.deepEqual(controller.dispatched, [['unrecorded', { rejected: 1, collision: 1, total: 2 }]]);

    await controller.refresh();
    assert.equal(state.textContent, 'Online · 2 offline scans not recorded by the server', 'the count stays');
    await controller.store.set('phil-checkin:hall:journal', [{ id: 'f', credential: 'T-1' }]);
    await controller.refresh();
    assert.deepEqual(controller.dispatched.at(-1), ['unrecorded', { rejected: 1, collision: 0, total: 3 }]);
});

test('a journal recorded whole announces nothing', async (t) => {
    const { controller, element, state } = await deskWithJournal(['a']);
    t.after(() => controller.disconnect());
    synchronise(500);

    await controller.refresh();

    assert.equal(state.textContent, 'Online');
    assert.equal(element.dataset.unrecorded, '0');
    assert.deepEqual(controller.dispatched, []);
});

test('the live region of the scans not recorded is written only when the count changes', async (t) => {
    const written = [];
    const unrecorded = {
        get textContent() {
            return written.at(-1) ?? '';
        },
        set textContent(text) {
            written.push(text);
        },
    };
    const { controller, state } = await deskWithJournal(['a'], {}, { lang: 'fr', targets: { unrecorded } });
    t.after(() => controller.disconnect());
    synchronise(500, () => 'rejected');

    await controller.refresh();
    await controller.refresh();

    assert.deepEqual(written, ['1 scan hors ligne non enregistré par le serveur']);
    assert.equal(state.textContent, 'En ligne');
});

test('a fresh manifest downloaded while the server refuses the journal keeps the holders admitted offline', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const { controller, element } = await desk(offlineConfig);
    t.after(() => controller.disconnect());

    online = false;
    await controller.check('CODE-1');
    online = true;
    answers['/_checkin/sync'] = { status: 403, body: { error: 'not_allowed' } };
    await controller.refresh();

    assert.equal(element.dataset.pending, '1');
    assert.equal(controller.manifest.entry(print('CODE-1')).inside, true);
    online = false;
    await controller.check('CODE-1');
    assert.equal(element.dataset.outcome, 'already_admitted');
});

const twoEntries = (entries, inside, issuedAt = now() - 10) => ({
    ...manifest(),
    issuedAt,
    credentials: [[print('CODE-1'), 'T-1', 'Élise', null, null, 2, entries, inside, false]],
});

/** Enters then sees out the holder of CODE-1, the network down, and leaves the network up. */
async function enterAndLeave(controller, direction) {
    online = false;
    direction.value = 'in';
    await controller.check('CODE-1');
    direction.value = 'out';
    await controller.check('CODE-1');
    direction.value = 'in';
    online = true;
}

for (const [name, lost] of [
    ['the network cut', new Error('network')],
    ['a server error', { status: 500, body: {} }],
    ['a server busy', { status: 503, body: { error: 'busy' } }],
    ['an answer without report', { status: 200, body: {} }],
]) {
    test(`scans recorded whose report is lost are not counted twice: ${name}`, async (t) => {
        answers['/_checkin/manifest'] = { status: 200, body: twoEntries(0, false) };
        const direction = { value: 'in' };
        const { controller, element } = await desk(offlineConfig, { targets: { direction } });
        t.after(() => controller.disconnect());
        await enterAndLeave(controller, direction);

        // The server recorded the entry and the exit, and its manifest counts them.
        answers['/_checkin/sync'] = lost;
        answers['/_checkin/manifest'] = { status: 200, body: twoEntries(1, false) };
        await controller.refresh();

        assert.equal(element.dataset.pending, '2');
        assert.equal(controller.manifest.entry(print('CODE-1')).entries, 1);
        const sent = requests.findLast(([, url]) => '/_checkin/sync' === url)[2].scans;

        synchronise(500);
        await controller.refresh();
        assert.deepEqual(requests.findLast(([, url]) => '/_checkin/sync' === url)[2].scans, sent, 'sent again as is');
        assert.equal(element.dataset.pending, '0');
        assert.equal(controller.manifest.entry(print('CODE-1')).entries, 1);

        online = false;
        await controller.check('CODE-1');
        assert.equal(element.dataset.outcome, 'admitted');
    });
}

test('a report lost with an expired manifest takes the new one, and counts the journal rather than admit twice', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const { controller, element } = await desk(offlineConfig);
    t.after(() => controller.disconnect());
    online = false;
    await controller.check('CODE-1');
    online = true;
    controller.manifest.data.expiresAt = now() - 1;
    answers['/_checkin/sync'] = new Error('network');

    await controller.refresh();

    assert.equal(controller.manifest.isValid(now()), true);
    online = false;
    await controller.check('CODE-1');
    assert.equal(element.dataset.outcome, 'already_admitted');
});

test('a manifest the device cannot keep is said until it is kept, in either store', async (t) => {
    const refuse = (name) => name.endsWith(':manifest');
    const indexedDB = fakeIndexedDB({ refuseWrites: refuse });
    const localStorage = new MemoryStorage(refuse);

    for (const [options, allow] of [
        [{ indexedDB, lang: 'en' }, () => (indexedDB.refuseWrites = false)],
        [{ indexedDB: null, localStorage, lang: 'en' }, () => (localStorage.refuse = false)],
    ]) {
        answers['/_checkin/manifest'] = { status: 200, body: manifest() };
        const { controller, element, state } = await desk(offlineConfig, options);
        t.after(() => controller.disconnect());
        assert.equal(element.dataset.listKept, 'false');
        assert.equal(state.textContent, 'Online · list not kept: do not close this page');

        allow();
        await controller.refresh();
        assert.equal(element.dataset.listKept, 'true');
        assert.equal(state.textContent, 'Online');
    }
});

test('a manifest in the memory of the page is not kept, and a desk without one says nothing of it', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const options = { indexedDB: null, localStorage: new MemoryStorage(true), lang: 'fr' };
    const memory = await desk(offlineConfig, options);
    t.after(() => memory.controller.disconnect());
    assert.equal(memory.element.dataset.listKept, 'false');
    assert.equal(memory.state.textContent, 'En ligne · liste non gardée : ne fermez pas cette page');

    const without = await desk({ ...offlineConfig, offline: false });
    t.after(() => without.controller.disconnect());
    assert.equal(without.element.dataset.listKept, undefined);
});

test('a page opened again without the network finds its manifest kept', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const indexedDB = fakeIndexedDB();
    const first = await desk(offlineConfig, { indexedDB });
    first.controller.disconnect();
    online = false;
    const again = await desk(offlineConfig, { indexedDB });
    t.after(() => again.controller.disconnect());

    assert.equal(again.element.dataset.listKept, 'true');
});

test('the attendance a scan online answers is kept for the scans made offline after it', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const { controller, element } = await desk(offlineConfig);
    t.after(() => controller.disconnect());
    answers['/_checkin/scan'] = {
        status: 200,
        body: { outcome: 'admitted', credential: { id: 'T-1', label: 'Élise' }, attendance: { entries: 1, inside: true } },
    };

    await controller.check('CODE-1');
    online = false;
    await controller.check('CODE-1');

    assert.equal(element.dataset.outcome, 'already_admitted');
});

test('an expired manifest decides nothing', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: { ...manifest(), expiresAt: now() - 1 } };
    const { controller, result } = await desk(offlineConfig);
    t.after(() => controller.disconnect());
    online = false;

    await controller.check('CODE-1');

    assert.equal(result.textContent, 'Offline, and no list of credentials on this device — (decided offline)');
});

test('a code the manifest does not hold is offered to the listeners of phil-checkin:lookup', async (t) => {
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const { controller, element, result } = await desk(offlineConfig);
    t.after(() => controller.disconnect());
    const asked = [];
    element.addEventListener('phil-checkin:lookup', (event) => {
        asked.push([event.detail.code, event.detail.checkpoint]);

        if ('SIGNED-7' === event.detail.code) {
            event.detail.respond(Promise.resolve({ id: 'S-7', label: 'Noé', validUntil: now() + 60 }));
            event.detail.respond({ id: 'ignored' });
        }

        if ('BAD' === event.detail.code) {
            event.detail.respond({ id: 7 });
        }

        if ('FAILING' === event.detail.code) {
            event.detail.respond(Promise.reject(new Error('bad signature')));
        }
    });
    online = false;

    await controller.check('SIGNED-7');
    assert.equal(result.textContent, 'Admitted — Noé — (decided offline)');
    assert.equal((await controller.journal.all()).at(-1).credential, 'S-7');
    await controller.check('SIGNED-7');
    assert.equal(element.dataset.outcome, 'already_admitted', 'the attendance of a looked-up credential is kept');

    for (const code of ['BAD', 'FAILING', 'SILENT']) {
        await controller.check(code);
        assert.equal(element.dataset.outcome, 'unknown');
    }

    await controller.check('CODE-1');
    assert.deepEqual(asked, [
        ['SIGNED-7', 'hall'],
        ['SIGNED-7', 'hall'],
        ['BAD', 'hall'],
        ['FAILING', 'hall'],
        ['SILENT', 'hall'],
    ]);
});

test('a scan the device cannot keep says so', async (t) => {
    const indexedDB = fakeIndexedDB({ refuseWrites: true });
    const { controller, result } = await desk(offlineConfig, { indexedDB });
    t.after(() => controller.disconnect());
    controller.manifest = (await import('../../assets/src/lib/offline.js')).Manifest.parse(manifest());
    online = false;

    await controller.check('CODE-1');

    assert.equal(result.textContent, 'Admitted — Élise — (decided offline) — not kept on this device');
    assert.equal(controller.dispatched.at(-1)[1].kept, false);
});

test('without IndexedDB the device keeps its identifier in localStorage, and without either in memory', async (t) => {
    const localStorage = new MemoryStorage();
    const first = await desk({ checkpoint: 'hall' }, { indexedDB: fakeIndexedDB({ refuseOpen: true }), localStorage });
    t.after(() => first.controller.disconnect());
    assert.equal(first.element.dataset.store, 'local');
    assert.match(first.controller.device, /^[0-9a-f]{32}$/);
    assert.equal(JSON.parse(localStorage.getItem('phil-checkin:device')), first.controller.device);

    const second = await desk({ checkpoint: 'hall', device: 'bad device!' }, { indexedDB: null, localStorage });
    t.after(() => second.controller.disconnect());
    assert.equal(second.controller.device, first.controller.device);

    const memory = await desk({ checkpoint: 'hall' }, { indexedDB: null, localStorage: new MemoryStorage(true) });
    t.after(() => memory.controller.disconnect());
    assert.equal(memory.element.dataset.store, 'memory');
    assert.match(memory.controller.device, /^[0-9a-f]{32}$/);
});

test('the labels follow the language of the page, and the configuration overrides them', async (t) => {
    answers['/_checkin/scan'] = {
        status: 200,
        body: { outcome: 'already_admitted', credential: { id: 'T-1', label: null }, attendance: { lastEntryAt: 0 } },
    };
    const { controller, result } = await desk(
        { checkpoint: 'hall', urls, messages: { online: 'Connecté' } },
        { lang: 'fr-CA' },
    );
    t.after(() => controller.disconnect());

    await controller.check('CODE-1');

    assert.match(result.textContent, /^Déjà admis à /);
    assert.equal(controller.stateTarget.textContent, 'Connecté');
});

test('the controller works without result and state targets', async (t) => {
    answers['/_checkin/scan'] = { status: 200, body: { outcome: 'admitted' } };
    const { controller, element } = await desk({ checkpoint: 'hall', urls }, { targets: { result: false, state: false } });
    t.after(() => controller.disconnect());

    await controller.check('CODE-1');

    assert.equal(element.dataset.outcome, 'admitted');
    assert.equal(element.dataset.pending, '0');
});

test('once disconnected, the controller hears neither codes nor the network', async () => {
    answers['/_checkin/scan'] = { status: 200, body: { outcome: 'admitted' } };
    const { controller, element, window } = await desk({ checkpoint: 'hall', urls });
    controller.disconnect();
    const before = requests.length;

    element.dispatchEvent(new CustomEvent('phil-checkin:code', { detail: { code: 'CODE-1' } }));
    window.dispatchEvent(new Event('online'));
    await new Promise((resolve) => setTimeout(resolve, 0));

    assert.equal(requests.length, before);
});

test('a ticket revoked, the network cut: the scan is refused from the manifest and journaled as such', async (t) => {
    const revoked = { ...manifest(), credentials: [[print('CODE-1'), 'T-1', null, null, null, 1, 0, false, true]] };
    answers['/_checkin/manifest'] = { status: 200, body: revoked };
    const { controller, element, result } = await desk(offlineConfig);
    t.after(() => controller.disconnect());
    online = false;

    await controller.check('CODE-1');

    assert.equal(element.dataset.outcome, 'revoked');
    assert.equal(result.textContent, 'Revoked — (decided offline)');
    assert.deepEqual(
        (await controller.journal.all()).map((scan) => [scan.credential, scan.outcome]),
        [['T-1', 'revoked']],
    );
    assert.equal(controller.manifest.entry(print('CODE-1')).entries, 0);
});

test('a code a listener answers offline stays revoked when the manifest revokes its credential', async (t) => {
    const revoked = { ...manifest(), credentials: [[print('CODE-1'), 'T-1', null, null, null, 1, 0, false, true]] };
    answers['/_checkin/manifest'] = { status: 200, body: revoked };
    const { controller, element } = await desk(offlineConfig);
    t.after(() => controller.disconnect());
    element.addEventListener('phil-checkin:lookup', (event) => {
        const answers = { 'SIGNED-T1': { id: 'T-1', revoked: false }, 'SIGNED-S9': { id: 'S-9', revoked: true }, 'SIGNED-S8': { id: 'S-8' } };
        event.detail.respond(answers[event.detail.code]);
    });
    online = false;

    await controller.check('SIGNED-T1');
    assert.equal(element.dataset.outcome, 'revoked');
    await controller.check('SIGNED-S9');
    assert.equal(element.dataset.outcome, 'revoked');
    await controller.check('SIGNED-S8');
    assert.equal(element.dataset.outcome, 'admitted');
});

test('a kiosk sees nobody out, shows no name and keeps nothing offline', async (t) => {
    answers['/_checkin/scan'] = { status: 200, body: { outcome: 'admitted', credential: { id: 'T-1', label: 'Élise' } } };
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const config = { ...offlineConfig, actions: ['check_in'] };
    const { controller, element, result } = await desk(config, { targets: { direction: { value: 'out' } } });
    t.after(() => controller.disconnect());

    assert.equal(controller.manifest, null);
    assert.equal(requests.length, 0, 'no manifest is asked for');

    await controller.check('CODE-1');
    assert.equal(element.dataset.outcome, 'not_allowed');
    assert.equal(result.textContent, 'Not allowed on this device');
    assert.equal(requests.length, 0, 'an exit is not sent');

    controller.directionTarget.value = 'in';
    await controller.check('CODE-1');
    assert.equal(result.textContent, 'Admitted');
    assert.deepEqual(controller.dispatched.at(-1)[1].credential, { id: 'T-1', label: null });

    online = false;
    await controller.check('CODE-1');
    assert.equal(element.dataset.outcome, 'offlineNoManifest');
});

test('a scanner shows the names and works offline', async (t) => {
    answers['/_checkin/scan'] = { status: 200, body: { outcome: 'admitted', credential: { id: 'T-1', label: 'Élise' } } };
    answers['/_checkin/manifest'] = { status: 200, body: manifest() };
    const config = { ...offlineConfig, actions: ['check_in', 'check_out', 'work_offline', 'show_holder'] };
    const { controller, result } = await desk(config);
    t.after(() => controller.disconnect());

    await controller.check('CODE-1');

    assert.equal(result.textContent, 'Admitted — Élise');
    assert.notEqual(controller.manifest, null);
});

const letIn = (id, label, toConfirm = true) => ({
    status: 200,
    body: { outcome: 'admitted', toConfirm, credential: { id, label }, attendance: { entries: 2, inside: true } },
});

test('a holder let in while their presence was to verify is said until the team confirms them', async (t) => {
    const targets = { toConfirm: { textContent: '' }, confirm: { hidden: true } };
    const { controller, element, code, result } = await desk({ checkpoint: 'hall', urls }, { targets });
    t.after(() => controller.disconnect());

    answers['/_checkin/scan'] = letIn('T-1', 'Élise');
    await controller.check('CODE-1');
    assert.equal(result.textContent, 'Admitted — Élise');
    assert.equal(targets.toConfirm.textContent, 'Presence was to verify, check who came in — Élise');
    assert.equal(targets.confirm.hidden, false);
    assert.equal(controller.dispatched.at(-1)[1].toConfirm, true);

    answers['/_checkin/scan'] = letIn('T-3', 'Omar', false);
    await controller.check('CODE-3');
    answers['/_checkin/scan'] = letIn('T-2', null);
    await controller.check('CODE-2');
    assert.equal(targets.toConfirm.textContent, 'Presence was to verify, check who came in — Élise — (2)');
    assert.equal(element.dataset.toConfirm, '2');

    controller.confirm();
    assert.deepEqual(controller.dispatched.at(-1), [
        'confirmed',
        { credential: { id: 'T-1', label: 'Élise' }, remaining: 1 },
    ]);
    assert.equal(targets.toConfirm.textContent, 'Presence was to verify, check who came in');
    assert.equal(targets.confirm.hidden, false);
    assert.equal(code.focused, 1);

    controller.confirm();
    assert.equal(targets.toConfirm.textContent, '');
    assert.equal(targets.confirm.hidden, true);
    assert.equal(element.dataset.toConfirm, '0');

    const count = controller.dispatched.length;
    controller.confirm();
    assert.equal(controller.dispatched.length, count);
});

test('without a target of its own, the warning goes with the result', async (t) => {
    answers['/_checkin/scan'] = letIn('T-1', 'Élise');
    const { controller, result } = await desk({ checkpoint: 'hall', urls }, { targets: { code: false }, lang: 'fr' });
    t.after(() => controller.disconnect());

    await controller.check('CODE-1');
    controller.confirm();

    assert.equal(result.textContent, 'Admis — Élise — Présence à vérifier, regardez qui est entré');
});

test('offline, an exit refused leaves the presence to verify, and the return is let in to confirm', async (t) => {
    const list = manifest();
    list.credentials = [
        [print('CODE-1'), 'T-1', 'Élise', null, null, null, 1, true, true],
        [print('CODE-2'), 'T-2', 'Omar', null, null, null, 1, true, false, true],
    ];
    answers['/_checkin/manifest'] = { status: 200, body: list };
    const targets = { direction: { value: 'out' }, toConfirm: { textContent: '' } };
    const { controller, element } = await desk(offlineConfig, { targets });
    t.after(() => controller.disconnect());
    online = false;

    await controller.check('CODE-1');
    assert.equal(element.dataset.outcome, 'revoked');
    assert.equal(controller.manifest.entry(print('CODE-1')).toVerify, true);
    assert.equal(targets.toConfirm.textContent, '');

    targets.direction.value = 'in';
    await controller.check('CODE-2');
    assert.equal(element.dataset.outcome, 'admitted');
    assert.equal(targets.toConfirm.textContent, 'Presence was to verify, check who came in — Omar');
    assert.equal(controller.manifest.entry(print('CODE-2')).toVerify, false);
});
