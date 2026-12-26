// The controller that moves an item by dragging it, under Node's test runner, on a page made of plain objects.

import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';

import CalendarController from '../../assets/src/editorial_calendar_controller.js';

class Node extends EventTarget {
    constructor(parent = null, dataset = {}) {
        super();
        Object.assign(this, { parent, dataset, over: false });
        this.classList = { toggle: (name, on) => { this.over = on; } };
    }

    closest(selector) {
        const name = selector.slice('[data-'.length, -1);
        return name in this.dataset ? this : (this.parent?.closest(selector) ?? null);
    }

    contains(other) {
        return other !== null && (other === this || this.contains(other.parent));
    }
}

globalThis.Element = Node;

let calendar, monday, tuesday, item, controller, fields, sent;

const send = (type, target) => {
    const event = new Event(type, { cancelable: true });
    Object.defineProperty(event, 'target', { value: target });
    event.dataTransfer = { setData: () => {} };
    // The listeners are on the calendar, wherever the event comes from.
    for (const listener of listeners[type] ?? []) {
        listener(event);
    }

    return event;
};

let listeners;

beforeEach(() => {
    listeners = {};
    sent = 0;
    calendar = new Node();
    calendar.addEventListener = (type, listener, { signal }) => {
        (listeners[type] ??= []).push(listener);
        signal.addEventListener('abort', () => { delete listeners[type]; });
    };
    monday = new Node(calendar, { day: '2026-05-04' });
    tuesday = new Node(calendar, { day: '2026-05-05' });
    item = new Node(monday, { item: 'one', revision: '3' });
    fields = { item: { value: '' }, revision: { value: '' }, day: { value: '' } };
    controller = new CalendarController();
    controller.element = calendar;
    controller.dayTargets = [monday, tuesday];
    controller.formTarget = { elements: { namedItem: (name) => fields[name] }, requestSubmit: () => { sent += 1; } };
    controller.connect();
});

test('an item dropped on another day is sent with its revision', () => {
    send('dragstart', item);
    assert.ok(send('dragover', new Node(tuesday)).defaultPrevented);
    assert.deepEqual([monday.over, tuesday.over], [false, true]);
    assert.ok(send('drop', new Node(tuesday)).defaultPrevented);
    assert.deepEqual([fields.item.value, fields.revision.value, fields.day.value, sent], ['one', '3', '2026-05-05', 1]);
    assert.equal(tuesday.over, false);
});

test('nothing is sent for its own day, nor outside of the days', () => {
    send('dragstart', item);

    for (const target of [new Node(monday), item, calendar]) {
        assert.equal(send('dragover', target).defaultPrevented, false);
        assert.equal(send('drop', target).defaultPrevented, false);
        send('dragstart', item);
    }

    assert.equal(sent, 0);
});

test('a link, a selected text or a file keeps what the browser does with it', () => {
    send('dragstart', new Node(item));
    assert.equal(send('dragover', tuesday).defaultPrevented, false);
    send('drop', tuesday);
    assert.equal(sent, 0);
});

test('a drag given up leaves nothing behind', () => {
    send('dragstart', item);
    send('dragover', tuesday);
    send('dragend', item);
    assert.equal(tuesday.over, false);
    send('drop', tuesday);
    assert.equal(sent, 0);
});

test('a page that leaves stops listening', () => {
    controller.disconnect();
    assert.deepEqual(listeners, {});
});
