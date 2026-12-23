import assert from 'node:assert/strict';
import { afterEach, beforeEach, test } from 'node:test';

import AbandonmentController, { fieldOf } from '../../assets/src/abandonment_controller.js';

const sent = [];
let controller;

beforeEach(() => {
    sent.length = 0;
    globalThis.window = new EventTarget();
    Object.defineProperty(globalThis, 'navigator', {
        configurable: true,
        value: { sendBeacon: (url, body) => sent.push([url, body.toString()]) },
    });
    controller = new AbandonmentController(new EventTarget(), { urlValue: '/forms/a/abandonment' });
    controller.connect();
});

afterEach(() => controller.disconnect());

function fill(name, value = 'secret') {
    const event = new Event('input');
    Object.defineProperty(event, 'target', { value: { name, value } });
    controller.element.dispatchEvent(event);
}

const leave = () => window.dispatchEvent(new Event('pagehide'));

test('the field of a control is its name, or the one it confirms', () => {
    assert.equal(fieldOf({ name: 'phil_form[team]' }), 'team');
    assert.equal(fieldOf({ name: 'phil_form[_confirm_email]' }), 'email');
    assert.equal(fieldOf({ name: 'phil_form[_token]' }), null);
    assert.equal(fieldOf({ name: 'q' }), null);
    assert.equal(fieldOf({}), null);
    assert.equal(fieldOf(null), null);
});

test('leaving sends the name of the last field touched, once, without its value', () => {
    fill('phil_form[name]');
    fill('phil_form[team]');
    fill('phil_form[_token]');
    leave();
    leave();

    assert.deepEqual(sent, [['/forms/a/abandonment', 'field=team']]);
});

test('a form never touched, or sent, is not abandoned', () => {
    leave();
    assert.deepEqual(sent, []);

    fill('phil_form[name]');
    controller.element.dispatchEvent(new Event('submit'));
    leave();
    assert.deepEqual(sent, []);
});

test('once disconnected, nothing is heard', () => {
    fill('phil_form[name]');
    controller.disconnect();
    leave();
    assert.deepEqual(sent, []);
});
