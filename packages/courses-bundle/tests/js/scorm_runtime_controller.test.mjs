import assert from 'node:assert/strict';
import { afterEach, beforeEach, mock, test } from 'node:test';

import Controller from '../../assets/src/scorm_runtime_controller.js';

let requests;
let beacons;
let answers;
let listeners;
let posted;
let assigned;
let submitted;

function frame() {
    return {
        src: '',
        contentWindow: {
            postMessage: (message, origin) => posted.push([message, origin]),
        },
    };
}

beforeEach(() => {
    requests = [];
    beacons = [];
    answers = [];
    listeners = {};
    posted = [];
    assigned = [];
    submitted = [];
    globalThis.window = {
        addEventListener: (name, listener) => {
            listeners[name] = listener;
        },
        removeEventListener: (name) => {
            delete listeners[name];
        },
        location: { assign: (url) => assigned.push(url) },
    };
    globalThis.fetch = async (url, options) => {
        requests.push([url, options]);
        const answer = answers.shift() ?? { status: 200, body: { errors: {}, token: 'next' } };

        if (answer instanceof Error) {
            throw answer;
        }

        return { status: answer.status, json: async () => answer.body };
    };
    Object.defineProperty(globalThis, 'navigator', {
        value: { sendBeacon: (url, blob) => beacons.push([url, blob]) > 0 },
        configurable: true,
    });
    globalThis.document = {
        createElement: () => {
            const element = { append: () => {}, requestSubmit: () => submitted.push(element) };

            return element;
        },
        body: { append: () => {} },
    };
});

function controller(values = {}) {
    const instance = new Controller();
    Object.assign(instance, {
        frameTarget: frame(),
        statusTarget: { textContent: '' },
        hasStatusTarget: true,
        frameUrlValue: 'https://content.example.org/_phil/scorm/frame.html',
        contentOriginValue: 'https://content.example.org',
        commitUrlValue: '/courses/scorm/commit',
        launchUrlValue: '/courses/c/activities/00000000-0000-0000-0000-000000000000/launch',
        outlineUrlValue: '/courses/c',
        tokenValue: 'first',
        csrfValue: 'csrf-token',
        stateValue: { version: '2004' },
        messagesValue: {
            saved: 'Saved',
            refused: 'Refused',
            error: 'Error',
            expired: 'Expired',
            ended: 'Ended',
            review: 'Reviewing',
            timeUp: 'Time up',
        },
        renewValue: 600,
        ...values,
    });
    instance.connect();

    return instance;
}

afterEach(() => {
    mock.timers.reset();
});

function message(instance, data, origin = 'https://content.example.org', source = instance.frameTarget.contentWindow) {
    listeners.message({ origin, source, data: { phil: 'scorm', ...data } });
}

test('the frame is handed the state once ready, from the content origin only', () => {
    const instance = controller();
    assert.equal(instance.frameTarget.src, 'https://content.example.org/_phil/scorm/frame.html');

    message(instance, { type: 'ready' }, 'https://evil.example.net');
    message(instance, { type: 'ready' }, 'https://content.example.org', {});
    listeners.message({ origin: 'https://content.example.org', source: instance.frameTarget.contentWindow, data: {} });
    assert.deepEqual(posted, []);

    message(instance, { type: 'ready' });
    assert.deepEqual(posted, [
        [{ phil: 'scorm', type: 'init', state: { version: '2004' } }, 'https://content.example.org'],
    ]);
    instance.disconnect();
});

test('the writes are committed in order, and the token renewed', async () => {
    const instance = controller();
    message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
    message(instance, { type: 'set', element: 'cmi.score.raw', value: '7' });
    message(instance, { type: 'set', element: 'cmi.location', value: 'p2' });
    message(instance, { type: 'set', element: 'cmi.bad', value: 3 });
    message(instance, { type: 'commit' });
    await instance.queue;

    assert.equal(requests.length, 1);
    const [url, options] = requests[0];
    assert.equal(url, '/courses/scorm/commit');
    assert.equal(options.method, 'POST');
    assert.equal(options.credentials, 'same-origin');
    assert.equal(options.keepalive, true);
    assert.deepEqual(JSON.parse(options.body), {
        token: 'first',
        csrf: 'csrf-token',
        values: { 'cmi.location': 'p2', 'cmi.score.raw': '7' },
        finish: false,
    });
    assert.equal(instance.tokenValue, 'next');
    assert.equal(instance.statusTarget.textContent, 'Saved');
    assert.deepEqual(instance.dispatched, [['committed', { errors: {}, ended: false, timeUp: false }]]);
    instance.disconnect();
});

test('values refused are said, values not sent are sent again', async () => {
    const instance = controller();
    answers.push({ status: 200, body: { errors: { 'cmi.x': 401 } } }, new Error('offline'), { status: 500, body: {} });
    message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
    await instance.flush(false);
    assert.equal(instance.statusTarget.textContent, 'Refused');
    assert.equal(instance.tokenValue, 'first');

    message(instance, { type: 'set', element: 'cmi.location', value: 'p2' });
    await instance.flush(false);
    assert.equal(instance.statusTarget.textContent, 'Error');
    message(instance, { type: 'set', element: 'cmi.suspend_data', value: 's' });
    assert.deepEqual(
        [...instance.pending],
        [
            ['cmi.location', 'p2'],
            ['cmi.suspend_data', 's'],
        ],
    );

    await instance.flush(false);
    assert.equal(instance.statusTarget.textContent, 'Error');
    assert.deepEqual(JSON.parse(requests[2][1].body).values, { 'cmi.location': 'p2', 'cmi.suspend_data': 's' });
    assert.deepEqual(
        [...instance.pending],
        [
            ['cmi.location', 'p2'],
            ['cmi.suspend_data', 's'],
        ],
    );
    instance.disconnect();
});

test('the end of a session goes to the next activity, or the outline', async () => {
    const next = controller();
    answers.push({ status: 200, body: { errors: {}, token: null, ended: true, next: 'a2' } });
    message(next, { type: 'terminate' });
    await next.queue;
    assert.equal(JSON.parse(requests[0][1].body).finish, true);
    assert.equal(submitted[0].action, '/courses/c/activities/a2/launch');
    assert.equal(submitted[0].method, 'post');
    assert.equal(next.ended, true);
    message(next, { type: 'commit' });
    await next.queue;
    assert.equal(requests.length, 1);
    next.leave();
    assert.deepEqual(beacons, []);

    const exit = controller();
    answers.push({ status: 200, body: { errors: {}, ended: true, exit: true } });
    await exit.flush(true);
    assert.deepEqual(assigned, ['/courses/c']);
});

test('a session refused or over stops committing', async () => {
    for (const [status, said] of [
        [409, 'Ended'],
        [403, 'Expired'],
    ]) {
        const instance = controller();
        answers.push({ status, body: { error: 'x' } });
        await instance.flush(false);
        assert.equal(instance.statusTarget.textContent, said);
        assert.equal(instance.ended, true);
    }
});

test('leaving the page ends the session with a beacon, else with fetch', async () => {
    const instance = controller();
    message(instance, { type: 'set', element: 'cmi.location', value: 'p9' });
    listeners.pagehide();
    assert.equal(beacons.length, 1);
    assert.equal(beacons[0][0], '/courses/scorm/commit');
    assert.equal(beacons[0][1].type, 'text/plain;charset=utf-8');
    assert.deepEqual(JSON.parse(await beacons[0][1].text()), {
        token: 'first',
        csrf: 'csrf-token',
        values: { 'cmi.location': 'p9' },
        finish: true,
    });
    instance.leave();
    assert.equal(beacons.length, 1);

    Object.defineProperty(globalThis, 'navigator', { value: { sendBeacon: () => false }, configurable: true });
    const fallback = controller();
    fallback.leave();
    assert.equal(requests.length, 1);
    assert.equal(requests[0][1].keepalive, true);
    assert.equal(JSON.parse(requests[0][1].body).finish, true);
});

test('an attempt open for review sends nothing', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller({ tokenValue: '', stateValue: { version: '1.2', review: true, remaining: 5 } });
    assert.equal(instance.statusTarget.textContent, 'Reviewing');
    assert.equal(listeners.pagehide, undefined);

    message(instance, { type: 'ready' });
    assert.equal(posted[0][0].state.review, true);
    message(instance, { type: 'set', element: 'cmi.core.lesson_status', value: 'failed' });
    message(instance, { type: 'commit' });
    message(instance, { type: 'terminate' });
    mock.timers.tick(3_600_000);
    await instance.queue;
    instance.leave();
    instance.disconnect();

    assert.deepEqual([requests, beacons, instance.dispatched], [[], [], []]);
    assert.equal(instance.statusTarget.textContent, 'Reviewing');
});

test('the deadline commits, and the time up ends the session', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller({ stateValue: { version: '2004', remaining: 30 }, renewValue: 3600 });
    answers.push(
        { status: 200, body: { errors: {}, token: 'second', remaining: 2 } },
        { status: 200, body: { errors: {}, token: null, ended: true, remaining: -1, time_up: true } },
    );
    message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
    mock.timers.tick(30_000);
    assert.equal(requests.length, 0);
    mock.timers.tick(1_000);
    await instance.queue;
    assert.equal(requests.length, 1);
    assert.deepEqual(JSON.parse(requests[0][1].body), {
        token: 'first',
        csrf: 'csrf-token',
        values: { 'cmi.location': 'p1' },
        finish: false,
    });
    assert.equal(instance.statusTarget.textContent, 'Saved');

    mock.timers.tick(2_999);
    assert.equal(requests.length, 1);
    mock.timers.tick(1);
    await instance.queue;
    assert.equal(requests.length, 2);
    assert.equal(JSON.parse(requests[1][1].body).token, 'second');
    assert.equal(instance.statusTarget.textContent, 'Time up');
    assert.equal(instance.ended, true);
    assert.deepEqual(instance.dispatched[1], ['committed', { errors: {}, ended: true, timeUp: true }]);

    mock.timers.tick(7_200_000);
    instance.leave();
    await instance.queue;
    assert.deepEqual([requests.length, beacons.length], [2, 0]);
});

test('a deadline already passed commits at once, and none is armed without one', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const late = controller({ stateValue: { version: '1.2', remaining: -40 }, renewValue: 3600 });
    mock.timers.tick(999);
    assert.equal(requests.length, 0);
    mock.timers.tick(1);
    await late.queue;
    assert.equal(requests.length, 1);
    late.disconnect();

    const free = controller({ stateValue: { version: '1.2', remaining: null }, renewValue: 3600 });
    answers.push({ status: 200, body: { errors: {}, token: 'next', remaining: null } });
    await free.flush(false);
    mock.timers.tick(3_599_000);
    assert.equal(requests.length, 2);
    free.disconnect();
});

test('an end of session that failed is sent again, once at a time, until it is kept', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller();
    answers.push(new Error('offline'), { status: 503, body: {} }, new Error('offline'), {
        status: 200,
        body: { errors: {}, token: null, ended: true, next: 'a2' },
    });
    message(instance, { type: 'set', element: 'cmi.score.scaled', value: '0.9' });
    message(instance, { type: 'set', element: 'cmi.completion_status', value: 'completed' });
    message(instance, { type: 'terminate' });
    await instance.queue;
    assert.equal(instance.statusTarget.textContent, 'Error');

    message(instance, { type: 'commit' });
    message(instance, { type: 'terminate' });
    await instance.queue;
    assert.equal(requests.length, 1, 'The content cannot hurry the resend.');

    for (const [delay, sent] of [
        [5_000, 2],
        [10_000, 3],
        [20_000, 4],
    ]) {
        mock.timers.tick(delay - 1);
        assert.equal(requests.length, sent - 1);
        mock.timers.tick(1);
        await instance.queue;
        assert.equal(requests.length, sent);
    }

    for (const [, options] of requests) {
        assert.deepEqual(JSON.parse(options.body), {
            token: 'first',
            csrf: 'csrf-token',
            values: { 'cmi.score.scaled': '0.9', 'cmi.completion_status': 'completed' },
            finish: true,
        });
    }

    assert.equal(instance.statusTarget.textContent, 'Saved');
    assert.equal(submitted.length, 1);
    mock.timers.tick(7_200_000);
    listeners.online();
    instance.disconnect();
    await instance.queue;
    assert.deepEqual([requests.length, beacons.length], [4, 0]);
});

test('the return of the network sends at once what failed, and nothing else', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller();
    listeners.online();
    await instance.queue;
    assert.equal(requests.length, 0);

    answers.push(new Error('offline'), { status: 200, body: { errors: {}, token: 'second' } }, new Error('offline'), {
        status: 200,
        body: { errors: {}, token: null, ended: true },
    });
    message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
    message(instance, { type: 'commit' });
    await instance.queue;
    listeners.online();
    listeners.online();
    await instance.queue;
    assert.equal(requests.length, 2);
    assert.deepEqual(JSON.parse(requests[1][1].body).values, { 'cmi.location': 'p1' });
    assert.equal(JSON.parse(requests[1][1].body).finish, false);

    message(instance, { type: 'terminate' });
    await instance.queue;
    listeners.online();
    await instance.queue;
    assert.equal(requests.length, 4);
    assert.deepEqual(
        [JSON.parse(requests[3][1].body).token, JSON.parse(requests[3][1].body).finish],
        ['second', true],
    );
    mock.timers.tick(60_000);
    await instance.queue;
    assert.equal(requests.length, 4);
    instance.disconnect();
});

test('the wait between two resends stops at a minute, and starts again after a success', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller({ renewValue: 36_000 });
    answers.push(...Array.from({ length: 7 }, () => new Error('offline')));
    await instance.flush(false);

    for (const delay of [5_000, 10_000, 20_000, 40_000, 60_000, 60_000]) {
        const sent = requests.length;
        mock.timers.tick(delay - 1);
        assert.equal(requests.length, sent);
        mock.timers.tick(1);
        await instance.queue;
        assert.equal(requests.length, sent + 1);
    }

    await instance.flush(false);
    answers.push(new Error('offline'));
    await instance.flush(false);
    mock.timers.tick(5_000);
    await instance.queue;
    assert.equal(requests.length, 10);
    instance.disconnect();
});

test('an end the server kept without its answer coming back is not sent a third time', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller();
    answers.push(new Error('the answer is lost'), { status: 409, body: { error: 'over' } });
    message(instance, { type: 'terminate' });
    await instance.queue;
    mock.timers.tick(5_000);
    await instance.queue;
    assert.equal(instance.statusTarget.textContent, 'Ended');
    mock.timers.tick(7_200_000);
    listeners.online();
    instance.leave();
    await instance.queue;
    assert.deepEqual([requests.length, beacons.length, submitted.length], [2, 0, 0]);
});

test('an answer that is not the endpoint’s, such as a sign-in page, saves nothing', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller();

    for (const body of [{}, null, { errors: null }]) {
        answers.push({ status: 200, body });
        message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
        await instance.flush(false);
        assert.equal(instance.statusTarget.textContent, 'Error');
        assert.deepEqual([...instance.pending], [['cmi.location', 'p1']]);
    }

    assert.deepEqual(instance.dispatched, []);
    instance.disconnect();
});

test('leaving the page after a failed end hands its values to a beacon, once', async () => {
    mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    const instance = controller();
    answers.push(new Error('offline'));
    message(instance, { type: 'set', element: 'cmi.score.scaled', value: '0.9' });
    message(instance, { type: 'terminate' });
    await instance.queue;
    listeners.pagehide();
    instance.disconnect();
    mock.timers.tick(60_000);
    await instance.queue;

    assert.deepEqual([requests.length, beacons.length], [1, 1]);
    const sent = JSON.parse(await beacons[0][1].text());
    assert.deepEqual([sent.values, sent.finish], [{ 'cmi.score.scaled': '0.9' }, true]);
    assert.equal(listeners.online, undefined);
});

test('leaving while the end is on its way sends it no second time, unless it fails', async () => {
    for (const [answer, expected] of [
        [{ status: 200, body: { errors: {}, ended: true, next: 'a2' } }, 0],
        [new Error('offline'), 1],
    ]) {
        beacons = [];
        let settle;
        const held = new Promise((resolve) => {
            settle = resolve;
        });
        const instance = controller();
        const answering = globalThis.fetch;
        globalThis.fetch = async (...request) => {
            await held;

            return answering(...request);
        };
        answers.push(answer);
        message(instance, { type: 'set', element: 'cmi.location', value: 'p9' });
        message(instance, { type: 'terminate' });
        await Promise.resolve();
        instance.disconnect();
        assert.equal(beacons.length, 0);
        settle();
        await instance.queue;
        globalThis.fetch = answering;

        assert.equal(beacons.length, expected);
        assert.equal(submitted.length, 0, 'A page already left goes nowhere.');
    }

    assert.deepEqual(JSON.parse(await beacons[0][1].text()).values, { 'cmi.location': 'p9' });
});

test('leaving while a commit is on its way hands its values too to the beacon, and sends nothing after', async () => {
    const instance = controller();
    let settle;
    const answering = globalThis.fetch;
    globalThis.fetch = async (...request) => {
        await new Promise((resolve) => {
            settle = resolve;
        });

        return answering(...request);
    };
    answers.push(new Error('offline'));
    message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
    message(instance, { type: 'commit' });
    await Promise.resolve();
    message(instance, { type: 'set', element: 'cmi.suspend_data', value: 's' });
    message(instance, { type: 'terminate' });
    instance.disconnect();
    settle();
    await instance.queue;
    globalThis.fetch = answering;

    assert.deepEqual([requests.length, beacons.length], [1, 1]);
    const sent = JSON.parse(await beacons[0][1].text());
    assert.deepEqual([sent.values, sent.finish], [{ 'cmi.location': 'p1', 'cmi.suspend_data': 's' }, true]);
});

test('values whose commit fails while the session ends go with its end', async () => {
    const instance = controller();
    answers.push(new Error('offline'), { status: 200, body: { errors: {}, ended: true } });
    message(instance, { type: 'set', element: 'cmi.location', value: 'p1' });
    message(instance, { type: 'commit' });
    message(instance, { type: 'terminate' });
    await instance.queue;

    assert.equal(requests.length, 2);
    assert.deepEqual(JSON.parse(requests[1][1].body).values, { 'cmi.location': 'p1' });
    assert.equal(instance.statusTarget.textContent, 'Saved');
    instance.disconnect();
});

test('a body too large for keepalive, counted in bytes, is sent without it', async () => {
    const instance = controller();
    message(instance, { type: 'set', element: 'cmi.suspend_data', value: 'é'.repeat(40_000) });
    await instance.flush(false);

    assert.equal(requests[0][1].keepalive, false);
    instance.disconnect();
});
