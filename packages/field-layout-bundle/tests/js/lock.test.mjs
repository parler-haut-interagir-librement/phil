// The lock controller, under Node's test runner, Stimulus resolved to a stub by `register.mjs`:
// `node --import ./tests/js/register.mjs --test tests/js`.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import LockController, { EDITABLE, LOGIC_EVENT, readOnlyCapable, restore } from '../../assets/src/lock_controller.js';

function control(attributes) {
    const element = {
        tagName: 'INPUT',
        type: 'text',
        value: '',
        defaultValue: '',
        checked: false,
        defaultChecked: false,
        readOnly: false,
        dataset: {},
        attributes: {},
        setAttribute(name, value) {
            this.attributes[name] = value;
        },
        removeAttribute(name) {
            delete this.attributes[name];

            if ('readonly' === name) {
                this.readOnly = false;
            }
        },
        ...attributes,
    };

    return element;
}

function option(value, selected, defaultSelected) {
    return { value, selected, defaultSelected };
}

function wrapper(handle, controls) {
    return { dataset: { fieldLayoutHandle: handle }, querySelectorAll: () => controls };
}

function form(wrappers) {
    const listeners = {};
    const events = [];

    return {
        listeners,
        events,
        addEventListener(type, listener, capture = false) {
            listeners[type] = { listener, capture };
        },
        removeEventListener(type, listener, capture = false) {
            if (listeners[type]?.listener === listener && listeners[type].capture === capture) {
                delete listeners[type];
            }
        },
        dispatchEvent(event) {
            events.push(event);
        },
        querySelectorAll: () => wrappers,
    };
}

function mount(element) {
    const controller = new LockController();
    controller.element = element;
    controller.connect();

    return controller;
}

function computed(values) {
    return { detail: { hidden: [], computed: values } };
}

test('the controls a browser keeps from changing under readonly', () => {
    assert.equal(readOnlyCapable(control({ tagName: 'TEXTAREA', type: 'textarea' })), true);
    assert.equal(readOnlyCapable(control({ type: 'date' })), true);
    assert.equal(readOnlyCapable(control({ type: 'checkbox' })), false);
    assert.equal(readOnlyCapable(control({ type: 'color' })), false);
    assert.equal(readOnlyCapable(control({ tagName: 'SELECT', type: 'select-one' })), false);
});

test('restoring puts back the rendered value and says whether it had changed', () => {
    const text = control({ value: 'changed', defaultValue: 'stored' });
    assert.equal(restore(text), true);
    assert.equal(text.value, 'stored');
    assert.equal(restore(text), false);

    const box = control({ type: 'checkbox', checked: true, defaultChecked: false });
    assert.equal(restore(box), true);
    assert.equal(box.checked, false);
    assert.equal(restore(box), false);

    const radio = control({ type: 'radio', checked: false, defaultChecked: true });
    assert.equal(restore(radio), true);
    assert.equal(radio.checked, true);

    const options = [option('a', false, true), option('b', true, false)];
    const select = control({ tagName: 'SELECT', type: 'select-one', options });
    assert.equal(restore(select), true);
    assert.deepEqual(
        options.map((item) => item.selected),
        [true, false],
    );
    assert.equal(restore(select), false);
});

test('a placement whose editability does not hold is locked with its stored value, the others unlocked', () => {
    const price = control({ value: '12', defaultValue: '10' });
    const notes = control({
        tagName: 'TEXTAREA',
        type: 'textarea',
        dataset: { fieldLayoutLocked: '' },
        readOnly: true,
        attributes: { 'aria-readonly': 'true', readonly: 'readonly' },
    });
    const title = control({ value: 'Free' });
    const element = form([wrapper('price', [price]), wrapper('notes', [notes]), wrapper('title', [title])]);
    const controller = mount(element);

    element.listeners[LOGIC_EVENT].listener(
        computed({ [`${EDITABLE}price`]: false, [`${EDITABLE}notes`]: true, other: false }),
    );

    assert.equal(price.readOnly, true);
    assert.equal(price.value, '10');
    assert.equal(price.attributes['aria-readonly'], 'true');
    assert.equal(price.dataset.fieldLayoutLocked, '');
    assert.equal(notes.readOnly, false);
    assert.equal(notes.attributes['aria-readonly'], undefined);
    assert.equal(notes.dataset.fieldLayoutLocked, undefined);
    assert.equal(title.dataset.fieldLayoutLocked, undefined);
    assert.deepEqual(controller.dispatched, [['change', { locked: ['price'] }]]);
    assert.equal(element.events.length, 1);
    assert.equal(element.events[0].type, 'change');
    assert.equal(element.events[0].bubbles, true);
});

test('only true unlocks, and a lock that changes no value judges nothing again', () => {
    const box = control({ type: 'checkbox' });
    const element = form([wrapper('consent', [box])]);
    const controller = mount(element);

    controller.apply({ [`${EDITABLE}consent`]: 1 });

    assert.equal(box.dataset.fieldLayoutLocked, '');
    assert.equal(box.readOnly, false);
    assert.equal(element.events.length, 0);

    controller.apply({ [`${EDITABLE}consent`]: true });
    assert.equal(box.dataset.fieldLayoutLocked, undefined);
    assert.equal(box.attributes['aria-readonly'], undefined);
});

test('an event without computed variables changes nothing', () => {
    const text = control({ dataset: { fieldLayoutLocked: '' } });
    const element = form([wrapper('title', [text])]);
    const controller = mount(element);

    element.listeners[LOGIC_EVENT].listener({ detail: undefined });

    assert.equal(text.dataset.fieldLayoutLocked, '');
    assert.deepEqual(controller.dispatched, [['change', { locked: [] }]]);
});

test('a locked checkbox, radio button or select ignores what would change it, a text and the moving keys do not', () => {
    const element = form([]);
    mount(element);
    const guard = element.listeners.click;
    assert.equal(guard.capture, true);
    assert.equal(element.listeners.keydown.capture, true);
    assert.equal(element.listeners.mousedown.capture, true);

    const event = (type, target, key = undefined) => ({
        type,
        target,
        key,
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    });

    const lockedBox = control({ type: 'checkbox', dataset: { fieldLayoutLocked: '' } });
    const click = event('click', lockedBox);
    guard.listener(click);
    assert.equal(click.prevented, true);

    const lockedSelect = control({ tagName: 'SELECT', type: 'select-one', dataset: { fieldLayoutLocked: '' } });
    const arrow = event('keydown', lockedSelect, 'ArrowDown');
    element.listeners.keydown.listener(arrow);
    assert.equal(arrow.prevented, true);

    for (const key of ['Tab', 'Shift', 'Escape']) {
        const kept = event('keydown', lockedSelect, key);
        element.listeners.keydown.listener(kept);
        assert.equal(kept.prevented, false);
    }

    const lockedText = control({ dataset: { fieldLayoutLocked: '' } });
    const typing = event('mousedown', lockedText);
    element.listeners.mousedown.listener(typing);
    assert.equal(typing.prevented, false);

    const freeBox = control({ type: 'checkbox' });
    const free = event('click', freeBox);
    guard.listener(free);
    assert.equal(free.prevented, false);

    const outside = event('click', null);
    guard.listener(outside);
    assert.equal(outside.prevented, false);
});

test('disconnecting removes every listener', () => {
    const element = form([]);
    const controller = mount(element);
    controller.disconnect();

    assert.deepEqual(Object.keys(element.listeners), []);
});
