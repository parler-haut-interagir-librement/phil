// The controller, on a fake page: an editor that is an event target, and a server that notes what it is asked.

import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';

import Collaboration from '../../assets/src/collaboration_controller.js';

const p = (id, text = id) => ({ id, type: 'paragraph', data: { text } });
const json = (...blocks) => JSON.stringify({ blocks });
const EDITOR = 'phil--block-editor-bundle--editor';
const NAMES = ['acquire', 'heartbeat', 'release', 'takeOver', 'leave', 'save', 'remove', 'presence'];
const held = (part, name = 'Bob') => ({
    status: 409,
    body: { error: 'held', lease: { part, holder: { id: 'bob', name } } },
});

let open = [];

globalThis.CustomEvent ??= class extends Event {
    constructor(type, options = {}) {
        super(type);
        this.detail = options.detail;
    }
};

/** A page with a document open; `answer(name, body)` replaces the server's 204. */
function page(blocks, answer = () => null) {
    const requests = [];
    const applied = [];
    const editor = new EventTarget();
    editor.querySelector = () => ({ value: json(...blocks) });
    const view = new EventTarget();
    const element = new EventTarget();
    element.ownerDocument = { documentElement: { lang: 'en' }, defaultView: view };
    element.querySelector = () => editor;
    globalThis.fetch = async (url, init) => {
        const body = undefined === init.body ? {} : JSON.parse(init.body);
        requests.push([url, body.part ?? body.id ?? body.block?.id ?? null, body, init.keepalive]);
        const given = (await answer(url, body)) ?? { status: 204, body: null };

        if (0 === given.status) {
            throw new Error('offline');
        }

        return {
            ok: given.status < 400,
            status: given.status,
            text: async () => (null === given.body ? '' : JSON.stringify(given.body)),
        };
    };

    for (const kind of ['apply', 'remove']) {
        editor.addEventListener('phil-block-editor:' + kind, (event) =>
            applied.push([kind, event.detail.block?.id ?? event.detail.id, event.detail.block?.data.text]),
        );
    }

    const controller = new Collaboration();
    Object.assign(controller, {
        element,
        configValue: {
            resource: 'page:1',
            holder: { id: 'ann' },
            urls: Object.fromEntries(NAMES.map((name) => [name, name])),
        },
        hasPresenceTarget: false,
        hasStatusTarget: true,
        statusTarget: { textContent: '' },
        hasLostTarget: false,
        lost: [],
    });
    controller.showLost = (message, text) => controller.lost.push(text);
    controller.connect();
    open.push(controller);

    const tell = (name, detail) => editor.dispatchEvent(new CustomEvent(EDITOR + ':' + name, { detail }));

    return {
        controller,
        applied,
        requests,
        focus: (id) => tell('focus', { id }),
        change: (...next) => tell('change', { json: json(...next) }),
        settle: () => controller.queue,
        sent: () =>
            requests.filter(([name]) => 'save' === name || 'remove' === name).map(([name, id]) => name + ' ' + id),
        leases: () => {
            const mine = new Set();
            requests.forEach(([name, id]) => {
                if ('acquire' === name) mine.add(id);
                if ('release' === name) mine.delete(id);
            });

            return [...mine];
        },
    };
}

afterEach(() => {
    for (const controller of open) {
        controller.disconnect();
    }

    open = [];
});

test('a paragraph split in two: the new block and the one left are both saved', async () => {
    const at = page([p('a', 'one two')]);
    at.focus('a');
    at.focus('b');
    at.change(p('a', 'one '), p('b', 'two'));
    await at.settle();

    assert.deepEqual(at.sent(), ['save b', 'save a']);
    assert.deepEqual(at.leases(), ['b']);
    assert.equal(at.controller.held, 'b');
});

test('the change told before the focus: the lease follows the writer and no other is kept', async () => {
    const at = page([p('a', 'one two')]);
    at.focus('a');
    at.change(p('a', 'one '), p('b', 'two'));
    at.focus('b');
    await at.settle();

    assert.deepEqual(at.sent(), ['save b', 'save a']);
    assert.deepEqual(at.leases(), ['b']);
});

test('an empty block deleted, then a block merged into the one before it', async () => {
    const at = page([p('a'), p('d')]);
    at.focus('d');
    at.focus('a');
    at.change(p('a'));
    await at.settle();
    assert.deepEqual(at.sent(), ['remove d']);
    assert.deepEqual(at.leases(), ['a']);

    const merged = page([p('a'), p('d')]);
    merged.focus('d');
    merged.focus('a');
    merged.change(p('a', 'ad'));
    await merged.settle();
    assert.deepEqual(merged.sent(), ['save a', 'remove d']);
});

test('the last letters of a block the writer left are sent', async () => {
    const at = page([p('a'), p('b')]);
    at.focus('a');
    at.focus('b');
    at.change(p('a', 'a!'), p('b'));
    await at.settle();

    assert.deepEqual(at.sent(), ['save a']);
    assert.deepEqual(at.leases(), ['b']);
});

test('a merge into a block someone else holds goes back whole, its text given to copy', async () => {
    const at = page([p('a', 'one'), p('d', 'two')], (name, { part }) =>
        'acquire' === name && 'a' === part ? held('a') : null,
    );
    at.change(p('a', 'onetwo'));
    await at.settle();

    assert.deepEqual(at.sent(), []);
    assert.deepEqual(at.applied, [
        ['apply', 'd', 'two'],
        ['apply', 'a', 'one'],
    ]);
    assert.deepEqual(at.controller.lost, ['onetwo']);
    assert.match(at.controller.statusTarget.textContent, /Bob/);
    assert.deepEqual(
        at.leases().filter((id) => 'a' !== id),
        [],
    );

    at.change(p('a', 'one'), p('d', 'two'));
    await at.settle();
    assert.deepEqual(at.sent(), []);
});

test('a split refused takes the new block away; an unrelated change stays', async () => {
    const refuse = (name, { part }) => ('acquire' === name && 'a' === part ? held('a') : null);
    const split = page([p('a', 'one two')], refuse);
    split.change(p('a', 'one '), p('b', 'two'));
    await split.settle();
    assert.deepEqual(split.applied, [
        ['apply', 'a', 'one two'],
        ['remove', 'b', undefined],
    ]);
    assert.deepEqual(split.controller.lost, ['one \n\ntwo']);

    const apart = page([p('a'), p('z')], refuse);
    apart.change(p('a', 'a!'), p('z', 'z!'));
    await apart.settle();
    assert.deepEqual(apart.applied, [['apply', 'a', 'a']]);
    await apart.controller.heartbeat();
    assert.deepEqual(apart.sent(), ['save z']);
});

test('what the network failed to take is sent again once, by the heartbeat', async () => {
    let offline = true;
    const at = page([p('a'), p('d')], (name) => (offline && 'save' === name ? { status: 0 } : null));
    at.change(p('a', 'ad'));
    await at.settle();
    assert.deepEqual(at.sent(), ['save a']);
    assert.deepEqual(at.leases(), []);

    offline = false;
    await at.controller.heartbeat();
    await at.controller.heartbeat();
    assert.deepEqual(at.sent(), ['save a', 'save a', 'remove d']);
});

test('a block the server refuses as it is waits for a change, and holds the removals back', async () => {
    const at = page([p('a'), p('b'), p('d')], (name, { block }) =>
        'save' === name && 'bad' === block.data.text ? { status: 400, body: null } : null,
    );
    at.change(p('a', 'bad'), p('b', 'b!'));
    await at.settle();
    await at.controller.heartbeat();
    assert.deepEqual(at.sent(), ['save a', 'save b']);

    at.change(p('a', 'good'), p('b', 'b!'));
    await at.settle();
    assert.deepEqual(at.sent(), ['save a', 'save b', 'save a', 'remove d']);
});

test('a policy that refuses a block does not stop the others', async () => {
    const at = page([p('a'), p('b')], (name, { part }) =>
        'acquire' === name && 'a' === part ? { status: 403, body: null } : null,
    );
    at.change(p('a', 'a!'), p('b', 'b!'));
    await at.settle();
    await at.controller.heartbeat();

    assert.deepEqual(at.sent(), ['save b']);
    assert.equal(at.requests.filter(([name, id]) => 'acquire' === name && 'a' === id).length, 1);
});

test('a block holding one another writer is in waits for them, announced once', async () => {
    let busy = true;
    const toggle = (text) => ({ id: 't', type: 'toggle', data: { text, blocks: [p('n')] } });
    const at = page([toggle('T')], (name) => (busy && 'save' === name ? held('n') : null));
    at.change(toggle('T!'));
    await at.settle();
    assert.equal(at.controller.statusTarget.textContent, 'Bob is editing this block.');
    assert.deepEqual(at.applied, []);

    busy = false;
    await at.controller.heartbeat();
    assert.deepEqual(at.sent(), ['save t', 'save t']);
});

test('a block another writer saved or removed is not sent back', async () => {
    const at = page([p('a'), p('d')]);
    const action = { kind: 'save', holder: 'bob', block: p('a', 'theirs'), list: 'root', after: null };
    globalThis.DOMParser = class {
        parseFromString() {
            const element = {
                getAttribute: (name) => ({ 'data-ujo': json(action.block), 'data-list': 'root' })[name] ?? null,
            };
            const stream = (verb, content) => ({
                getAttribute: (name) =>
                    ({
                        action: verb,
                        target: 'phil-edit-lock-block-' + ('replace' === verb ? 'a' : 'd'),
                        'data-holder': 'bob',
                    })[name] ?? null,
                querySelector: () => ({ content }),
            });

            return {
                body: {
                    querySelectorAll: () => [stream('replace', { firstElementChild: element }), stream('remove', null)],
                },
            };
        }
    };
    at.controller.receive('');
    delete globalThis.DOMParser;
    assert.deepEqual(at.applied, [
        ['apply', 'a', 'theirs'],
        ['remove', 'd', undefined],
    ]);

    at.change(p('a', 'theirs'));
    await at.settle();
    assert.deepEqual(at.sent(), []);

    at.change(p('a', 'theirs, then mine'));
    await at.settle();
    assert.deepEqual(at.sent(), ['save a']);
});

test('without its endpoints the controller sends nothing', async () => {
    const at = page([p('a')]);
    at.controller.client.urls = null;
    at.change(p('a', 'a!'));
    await at.settle();

    assert.deepEqual(at.sent(), []);
});

/** An answer kept until it is let go. */
function gate() {
    let letGo;
    const wait = new Promise((resolve) => {
        letGo = resolve;
    });

    return { wait, letGo };
}

const turns = () => new Promise((resolve) => setTimeout(resolve, 5));

test('an editor closed while the writer changes blocks asks for no other', async () => {
    const { wait, letGo } = gate();
    const at = page([p('a'), p('b')], async (name) => ('release' === name ? wait : null));
    at.focus('a');
    await at.settle();
    at.focus('b');
    await turns();
    at.controller.disconnect();
    letGo(null);
    await at.settle();

    assert.deepEqual(
        at.requests.filter(([name]) => 'acquire' === name).map(([, id]) => id),
        ['a'],
    );
});

test('a lease granted to an editor closed meanwhile is given back, and the editor works once reconnected', async () => {
    const { wait, letGo } = gate();
    const at = page([p('a'), p('b')], async (name, { part }) => ('acquire' === name && 'b' === part ? wait : null));
    at.focus('b');
    await turns();
    at.controller.disconnect();
    letGo(null);
    await at.settle();
    assert.deepEqual(at.requests.at(-1).slice(0, 2), ['release', 'b']);
    assert.equal(at.requests.at(-1)[3], true);

    at.controller.connect();
    at.change(p('a', 'a!'), p('b'));
    await at.settle();
    assert.deepEqual(at.sent(), ['save a']);
});

test('a change still being sent when the editor closes stops there', async () => {
    const { wait, letGo } = gate();
    const at = page([p('a'), p('b')], async (name) => ('save' === name ? wait : null));
    at.change(p('a', 'a!'), p('b', 'b!'));
    await turns();
    at.controller.disconnect();
    letGo(null);
    await at.settle();

    assert.deepEqual(at.sent(), ['save a']);
});
