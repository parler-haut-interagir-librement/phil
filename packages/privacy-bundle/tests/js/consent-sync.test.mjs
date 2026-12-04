// The consent across tabs, under Node's test runner: `BroadcastChannel`, the page lifecycle and both storages faked.

import assert from 'node:assert/strict';
import { afterEach, beforeEach, test } from 'node:test';

import ConsentController, { CHANNEL } from '../../assets/src/consent_controller.js';

let reloads;
let channels;
let listeners;

class FakeChannel {
    constructor(name) {
        this.name = name;
        this.sent = [];
        this.closed = false;
        channels.push(this);
    }

    postMessage(data) {
        this.sent.push(data);
    }

    close() {
        this.closed = true;
    }
}

class FakeStorage {
    constructor(entries) {
        this.entries = new Map(Object.entries(entries));
    }

    get length() {
        return this.entries.size;
    }

    key(index) {
        return [...this.entries.keys()][index] ?? null;
    }

    removeItem(key) {
        this.entries.delete(key);
    }

    keys() {
        return [...this.entries.keys()];
    }
}

const target = () => {
    const handlers = {};

    return {
        handlers,
        addEventListener(name, handler) {
            handlers[name] = handler;
        },
        removeEventListener(name, handler) {
            if (handlers[name] === handler) {
                delete handlers[name];
            }
        },
    };
};

const controller = (granted = [], url = '/privacy-choices/consent') => {
    const instance = new ConsentController();
    instance.grantedValue = granted;
    instance.dismissValue = false;
    instance.urlValue = url;
    instance.element = { hidden: true, querySelector: () => null };
    instance.events = [];
    instance.dispatch = (name, options) => instance.events.push([name, options.detail]);

    return instance;
};

beforeEach(() => {
    reloads = 0;
    channels = [];
    listeners = { window: target(), document: target() };
    globalThis.BroadcastChannel = FakeChannel;
    globalThis.window = { location: { reload: () => reloads++ }, ...listeners.window };
    globalThis.document = { querySelectorAll: () => [], importNode: (content) => content, ...listeners.document };
    globalThis.localStorage = new FakeStorage({ player: '1', 'yt-a': '1', 'yt-b': '1', kept: '1' });
    globalThis.sessionStorage = new FakeStorage({ tab: '1', other: '1' });
});

afterEach(() => {
    delete globalThis.fetch;
    delete globalThis.BroadcastChannel;
    delete globalThis.localStorage;
    delete globalThis.sessionStorage;
});

test('a tab listens on the channel and on its return, and stops when it goes', () => {
    const instance = controller();
    instance.connect();

    assert.equal(channels.length, 1);
    assert.equal(channels[0].name, CHANNEL);
    assert.equal(CHANNEL, 'phil-privacy-consent');
    assert.equal(typeof listeners.window.handlers.pageshow, 'function');
    assert.equal(typeof listeners.document.handlers.resume, 'function');

    instance.disconnect();

    assert.equal(channels[0].closed, true);
    assert.equal(instance.channel, undefined);
    assert.deepEqual(listeners.window.handlers, {});
    assert.deepEqual(listeners.document.handlers, {});
});

test('without BroadcastChannel a tab still reads the choice on its return', () => {
    delete globalThis.BroadcastChannel;
    const instance = controller();
    instance.connect();

    assert.equal(channels.length, 0);
    assert.equal(instance.channel, undefined);
    instance.disconnect();
});

test('a decision is sent to the other tabs with what to forget', async () => {
    const instance = controller(['analytics']);
    instance.connect();
    globalThis.FormData = class {};
    globalThis.fetch = async () => ({
        ok: true,
        json: async () => ({ granted: [], forget: [{ name: 'player', storage: 'local_storage' }] }),
    });

    await instance.submit({ target: { action: '/consent' }, preventDefault() {} });

    assert.deepEqual(channels[0].sent, [{ granted: [], forget: [{ name: 'player', storage: 'local_storage' }] }]);
    assert.equal(reloads, 1);
    assert.deepEqual(globalThis.localStorage.keys(), ['yt-a', 'yt-b', 'kept']);
});

test('an answer without forget forgets nothing', async () => {
    const instance = controller(['analytics']);
    instance.connect();
    globalThis.FormData = class {};
    globalThis.fetch = async () => ({ ok: true, json: async () => ({ granted: ['analytics'], forget: 'player' }) });

    await instance.submit({ target: { action: '/consent' }, preventDefault() {} });

    assert.deepEqual(channels[0].sent, [{ granted: ['analytics'], forget: [] }]);
    assert.equal(globalThis.localStorage.length, 4);
});

test('a withdrawal in another tab reloads this one and forgets its storage', () => {
    const instance = controller(['analytics', 'videos']);
    instance.connect();

    channels[0].onmessage({
        data: {
            granted: ['analytics'],
            forget: [
                { name: 'yt-*', storage: 'local_storage' },
                { name: 'tab', storage: 'session_storage' },
            ],
        },
    });

    assert.equal(reloads, 1);
    assert.deepEqual(globalThis.localStorage.keys(), ['player', 'kept']);
    assert.deepEqual(globalThis.sessionStorage.keys(), ['other']);
    assert.deepEqual(instance.grantedValue, ['analytics']);
});

test('a message that changes nothing, or is not a decision, is ignored', () => {
    const instance = controller(['analytics', 'videos']);
    instance.connect();

    channels[0].onmessage({ data: { granted: ['videos', 'analytics'] } });
    channels[0].onmessage({ data: { granted: 'analytics' } });
    channels[0].onmessage({ data: { granted: [1] } });
    channels[0].onmessage({ data: null });
    channels[0].onmessage({});

    assert.equal(reloads, 0);
    assert.deepEqual(instance.events, []);
});

test('a grant in another tab brings its templates to life without a reload', () => {
    const instance = controller([]);
    instance.connect();

    channels[0].onmessage({ data: { granted: ['analytics'], forget: 'nothing' } });

    assert.equal(reloads, 0);
    assert.deepEqual(instance.events, [['changed', { granted: ['analytics'] }]]);
});

test('a decision of the same length but other categories is applied', () => {
    const instance = controller(['analytics']);
    instance.connect();

    channels[0].onmessage({ data: { granted: ['videos'] } });

    assert.equal(reloads, 1);
});

test('entries to forget that are not storage are skipped', () => {
    const instance = controller([]);

    instance.forget([
        null,
        { name: 'player', storage: 'indexeddb' },
        { name: 3, storage: 'local_storage' },
        { name: 'kept', storage: 'local_storage' },
    ]);

    assert.deepEqual(globalThis.localStorage.keys(), ['player', 'yt-a', 'yt-b']);
});

test('a page shown from the back-forward cache reads the choice again', async () => {
    const instance = controller(['analytics']);
    instance.connect();
    const requests = [];
    globalThis.fetch = async (url, options) => {
        requests.push([url, options]);

        return { ok: true, json: async () => ({ granted: [] }) };
    };

    listeners.window.handlers.pageshow({ persisted: false });
    assert.equal(requests.length, 0);

    listeners.window.handlers.pageshow({ persisted: true });
    await new Promise((resolve) => setImmediate(resolve));

    assert.deepEqual(requests, [
        [
            '/privacy-choices/consent',
            { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' },
        ],
    ]);
    assert.equal(reloads, 1);
});

test('a frozen tab that resumes reads the choice again', async () => {
    const instance = controller(['analytics']);
    instance.connect();
    globalThis.fetch = async () => ({ ok: true, json: async () => ({ granted: ['analytics'] }) });

    listeners.document.handlers.resume();
    await new Promise((resolve) => setImmediate(resolve));

    assert.equal(reloads, 0);
});

test('a failed reading keeps the page as it is', async () => {
    const instance = controller(['analytics']);
    globalThis.fetch = async () => ({ ok: false, json: async () => ({ granted: [] }) });
    await instance.refresh();

    globalThis.fetch = async () => {
        throw new Error('offline');
    };
    await instance.refresh();

    assert.equal(reloads, 0);
});

test('without a url the form of the controller is read, and nothing without one', async () => {
    const requests = [];
    globalThis.fetch = async (url) => {
        requests.push(url);

        return { ok: true, json: async () => ({ granted: [] }) };
    };
    const instance = controller([], '');
    instance.element.querySelector = (selector) => (selector === 'form' ? { action: '/choices' } : null);
    await instance.refresh();

    const bare = controller([], '');
    bare.element = {};
    await bare.refresh();

    assert.deepEqual(requests, ['/choices']);
});
