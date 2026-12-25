import assert from 'node:assert/strict';
import { test } from 'node:test';

import Logout from '../../assets/src/web_push_logout_controller.js';

/** A sign-out form in a browser whose service workers answer `getRegistration`; the patience runs out at once. */
function form(getRegistration, patience = () => {}) {
    const sent = [];
    const listeners = [];
    const controller = new Logout();
    controller.workerValue = '/push-worker.js';
    controller.element = {
        ownerDocument: {
            defaultView: { navigator: getRegistration ? { serviceWorker: { getRegistration } } : {}, setTimeout: patience },
        },
        addEventListener: (_, listener) => listeners.push(listener),
        removeEventListener: (_, listener) => listeners.splice(listeners.indexOf(listener), 1),
        requestSubmit: (submitter) => submit(submitter),
    };

    /** As the browser does: the listeners first, then the form is sent unless one prevented it. */
    const submit = (submitter = null, defaultPrevented = false) => {
        const event = { submitter, defaultPrevented, preventDefault: () => Object.assign(event, { defaultPrevented: true }) };
        const waits = listeners.map((listener) => listener(event));

        if (!event.defaultPrevented) {
            sent.push(submitter);
        }

        return Promise.all(waits);
    };

    controller.connect();

    return { controller, listeners, sent, submit };
}

test('the subscription is dropped, then the form sent once with its button', async () => {
    const steps = [];
    const { sent, submit } = form(async (url) => {
        steps.push(url);

        return { pushManager: { getSubscription: async () => ({ unsubscribe: async () => steps.push(sent.length) }) } };
    });

    const first = submit('button');
    await submit('button');
    assert.deepEqual(sent, []);
    await first;

    assert.deepEqual(steps, ['/push-worker.js', 0]);
    assert.deepEqual(sent, ['button']);
});

test('the form is sent whatever the browser answers', async () => {
    for (const answer of [
        async () => undefined,
        async () => ({}),
        async () => ({ pushManager: { getSubscription: async () => null } }),
        async () => {
            throw new Error('Not allowed');
        },
    ]) {
        const { sent, submit } = form(answer);

        await submit();

        assert.deepEqual(sent, [null]);
    }
});

test('the form is sent after two seconds when the browser does not answer', async () => {
    const delays = [];
    const { sent, submit } = form(
        () => new Promise(() => {}),
        (resolve, delay) => {
            delays.push(delay);
            resolve();
        },
    );

    await submit();

    assert.deepEqual(delays, [2000]);
    assert.deepEqual(sent, [null]);
});

test('a browser without service workers, or a form another listener stopped, is left alone', async () => {
    const without = form(null);
    without.submit();
    assert.deepEqual(without.sent, [null]);

    let asked = 0;
    const stopped = form(async () => {
        asked += 1;
    });
    await stopped.submit(null, true);
    assert.equal(asked, 0);
    assert.deepEqual(stopped.sent, []);

    stopped.controller.disconnect();
    assert.deepEqual(stopped.listeners, []);
});
