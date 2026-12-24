import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';

import WebPush from '../../assets/src/web_push_controller.js';

const KEY = 'BAEC_-8';
const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc';
const fetched = globalThis.fetch;

afterEach(() => {
    globalThis.fetch = fetched;
});

/** A browser with a subscription, made with `key`, on a page of the current member; the site gives `answer`. */
function browser(answer, { key = [4, 1, 2, 255, 239], subscribed = true, drops = true } = {}) {
    const calls = { asked: [], dropped: 0 };
    let current = subscribed
        ? {
              endpoint: ENDPOINT,
              options: { applicationServerKey: null === key ? null : new Uint8Array(key).buffer },
              unsubscribe: async () => {
                  calls.dropped += 1;
                  current = drops ? null : current;

                  return drops;
              },
          }
        : null;
    const registration = {
        pushManager: {
            getSubscription: async () => current,
            subscribe: async () => {
                current = {
                    endpoint: ENDPOINT,
                    toJSON: () => ({ endpoint: ENDPOINT, keys: { p256dh: 'p', auth: 'a' } }),
                    unsubscribe: async () => {
                        calls.dropped += 1;
                        current = null;

                        return true;
                    },
                };

                return current;
            },
        },
    };
    const controller = new WebPush();
    const attributes = {};
    controller.element = {
        hidden: true,
        ownerDocument: {
            defaultView: {
                navigator: { serviceWorker: { register: async () => registration } },
                PushManager: class {},
                Notification: class {
                    static requestPermission = async () => 'granted';
                },
            },
        },
    };
    controller.configValue = {
        worker: '/push-worker.js',
        key: KEY,
        token: 't',
        urls: { status: '/push/status', subscribe: '/push/subscribe', unsubscribe: '/push/unsubscribe' },
        messages: { on: 'On.', off: 'Off.', failed: 'Failed.' },
    };
    controller.buttonTarget = { disabled: false, setAttribute: (name, value) => Object.assign(attributes, { [name]: value }) };
    controller.hasStatusTarget = true;
    controller.statusTarget = { textContent: '' };
    globalThis.fetch = async (url, options) => {
        calls.asked.push([url, options.method, JSON.parse(options.body).endpoint]);

        if (answer instanceof Error) {
            throw answer;
        }

        return answer;
    };

    return { controller, calls, attributes };
}

const json = (body) => ({ ok: true, status: 200, json: async () => body });

test('a subscription left by another member is dropped, and the button is off', async () => {
    for (const key of [undefined, null]) {
        const { controller, calls, attributes } = browser(json({ subscribed: false }), { key });

        await controller.connect();

        assert.deepEqual(calls.asked, [['/push/status', 'POST', ENDPOINT]]);
        assert.equal(calls.dropped, 1);
        assert.equal(attributes['aria-pressed'], 'false');
        assert.equal(controller.element.hidden, false);
    }
});

test('a subscription the browser would not drop leaves the button on', async () => {
    const { controller, attributes } = browser(json({ subscribed: false }), { drops: false });

    await controller.connect();

    assert.equal(attributes['aria-pressed'], 'true');
});

test('the subscription of the member is kept', async () => {
    const { controller, calls, attributes } = browser(json({ subscribed: true }));

    await controller.connect();

    assert.equal(calls.dropped, 0);
    assert.equal(attributes['aria-pressed'], 'true');
});

test('without a clear answer nothing is dropped', async () => {
    const answers = [{ ok: false, status: 500 }, { ok: false, status: 403 }, new TypeError('Failed to fetch'), json({}), json(null)];

    for (const answer of answers) {
        const { controller, calls, attributes } = browser(answer);

        await controller.connect();

        assert.equal(calls.dropped, 0);
        assert.equal(attributes['aria-pressed'], 'true');
        assert.equal(controller.element.hidden, false);
    }
});

test('the subscription of another tool is left alone', async () => {
    for (const key of [[4, 1, 2, 255, 238], [4, 1, 2, 255]]) {
        const { controller, calls } = browser(json({ subscribed: false }), { key });

        await controller.connect();

        assert.deepEqual(calls.asked, []);
        assert.equal(calls.dropped, 0);
    }
});

test('a browser without a subscription asks nothing, then turns on and off', async () => {
    const { controller, calls, attributes } = browser(json({ subscribed: true }), { subscribed: false });

    await controller.connect();
    assert.deepEqual(calls.asked, []);
    assert.equal(attributes['aria-pressed'], 'false');

    await controller.toggle();
    assert.equal(attributes['aria-pressed'], 'true');
    assert.equal(controller.statusTarget.textContent, 'On.');

    await controller.toggle();
    assert.equal(attributes['aria-pressed'], 'false');
    assert.equal(controller.statusTarget.textContent, 'Off.');
    assert.deepEqual(
        calls.asked.map(([url]) => url),
        ['/push/subscribe', '/push/unsubscribe'],
    );
    assert.equal(controller.buttonTarget.disabled, false);
});

test('a subscription the site refuses is dropped and said', async () => {
    const { controller, calls, attributes } = browser({ ok: false, status: 422 }, { subscribed: false });

    await controller.connect();
    await controller.toggle();

    assert.equal(calls.dropped, 1);
    assert.equal(attributes['aria-pressed'], 'false');
    assert.equal(controller.statusTarget.textContent, 'Failed.');
});
