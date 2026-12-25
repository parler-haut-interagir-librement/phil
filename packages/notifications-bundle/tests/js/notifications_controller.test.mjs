import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';

import Notifications from '../../assets/src/notifications_controller.js';

const UNREAD = 'phil-notifications-item--unread';
const fetched = globalThis.fetch;
let page;

afterEach(() => {
    globalThis.fetch = fetched;
});

/** As much of an element as the controller reads: a tree, a class list and the four selectors it asks for. */
class Element {
    constructor(name, properties = {}, children = []) {
        this.name = name;
        this.children = [];
        this.parent = null;
        this.classes = new Set();
        this.classList = { remove: (value) => this.classes.delete(value), contains: (value) => this.classes.has(value) };
        Object.assign(this, properties);

        for (const child of children) {
            child.parent = this;
            this.children.push(child);
        }
    }

    get descendants() {
        return this.children.flatMap((child) => [child, ...child.descendants]);
    }

    get nextElementSibling() {
        return this.parent?.children[this.parent.children.indexOf(this) + 1] ?? null;
    }

    get previousElementSibling() {
        return this.parent?.children[this.parent.children.indexOf(this) - 1] ?? null;
    }

    matches(selector) {
        return {
            form: this instanceof Form,
            button: 'button' === this.name,
            [`.${UNREAD}`]: this.classes.has(UNREAD),
            '[data-phil-notifications-unread]': 'mark' === this.name,
            '[data-notification-id]': 'item' === this.name,
        }[selector];
    }

    querySelectorAll(selector) {
        return this.descendants.filter((element) => element.matches(selector));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    closest(selector) {
        return this.matches(selector) ? this : (this.parent?.closest(selector) ?? null);
    }

    contains(element) {
        return this === element || this.descendants.includes(element);
    }

    focus() {
        page.activeElement = this;
    }

    remove() {
        this.parent.children.splice(this.parent.children.indexOf(this), 1);
        this.parent = null;
    }
}

class Form extends Element {
    constructor(action) {
        super('form', { action: `https://site.example/notifications/${action}` }, [new Element('button')]);
    }

    hasAttribute(name) {
        return 'data-phil-notifications-form' === name;
    }
}

function item(id, unread = true, marked = true) {
    const element = new Element('item', {}, [
        ...(unread && marked ? [new Element('mark')] : []),
        ...(unread ? [new Form(`${id}/read`)] : []),
        new Form(`${id}/archive`),
    ]);

    if (unread) {
        element.classes.add(UNREAD);
    }

    return element;
}

/** The bell and its panel, answered by the centre's responses in turn. */
function bell(items, ...answers) {
    page = { activeElement: null };
    const all = new Form('read-all');
    const button = new Element('button');
    const root = new Element('bell', { ownerDocument: page }, [button, all, new Element('list', {}, items)]);
    const controller = new Notifications();
    const said = [];
    const status = {
        set textContent(text) {
            said.push(text);
        },
    };
    controller.element = root;
    controller.window = { HTMLFormElement: Form, FormData: class {} };
    controller.config = { token: 't', failed: 'Failed.', unread: { none: 'No unread notification', some: 'Unread: %count%' } };
    Object.assign(controller, {
        hasButtonTarget: true,
        buttonTarget: button,
        hasCountTarget: true,
        countTarget: { textContent: '3', hidden: false },
        hasCountLabelTarget: true,
        countLabelTarget: { textContent: '3 unread notifications' },
        hasStatusTarget: true,
        statusTarget: status,
    });
    globalThis.fetch = async () => {
        const answer = answers.shift();

        if (answer instanceof Error) {
            throw answer;
        }

        return answer;
    };

    return { controller, all, button, root, said };
}

const json = (body) => ({ ok: true, status: 200, json: async () => body });
const form = (element, action) => element.querySelectorAll('form').find((each) => each.action.endsWith(action)) ?? null;
const send = (controller, target) => controller.submit({ target, preventDefault: () => {} });

test('a notification marked read loses its mark and its form, and the archive button takes the focus', async () => {
    const first = item('a');
    const { controller, said } = bell([first], json({ unread: 2 }));
    form(first, '/read').querySelector('button').focus();

    await send(controller, form(first, '/read'));

    assert.equal(first.classes.has(UNREAD), false);
    assert.equal(first.querySelector('[data-phil-notifications-unread]'), null);
    assert.equal(form(first, '/read'), null);
    assert.equal(page.activeElement, form(first, '/archive').querySelector('button'));
    assert.equal(controller.countTarget.textContent, '2');
    assert.equal(controller.countLabelTarget.textContent, 'Unread: 2');
    assert.deepEqual(said, ['']);
});

test('the focus stays where the reader has moved it', async () => {
    const first = item('a');
    const { controller, all } = bell([first], json({ unread: 0 }), json({ unread: 0 }));
    all.querySelector('button').focus();

    await send(controller, form(first, '/read'));
    await send(controller, form(first, '/archive'));

    assert.equal(page.activeElement, all.querySelector('button'));
    assert.equal(controller.countTarget.hidden, true);
});

test('a list without the mark of the bundle still works', async () => {
    const first = item('a', true, false);
    const { controller } = bell([first], json({ unread: 0 }));

    await send(controller, form(first, '/read'));

    assert.equal(first.classes.has(UNREAD), false);
    assert.equal(form(first, '/read'), null);
});

test('marking all read does the same to every unread notification', async () => {
    const items = [item('a'), item('b', false), item('c')];
    const { controller, all } = bell(items, json({ unread: 0 }));
    all.querySelector('button').focus();

    await send(controller, all);

    for (const each of items) {
        assert.equal(each.classes.has(UNREAD), false);
        assert.equal(each.querySelector('[data-phil-notifications-unread]'), null);
        assert.deepEqual(each.querySelectorAll('form'), [form(each, '/archive')]);
    }

    assert.equal(page.activeElement, all.querySelector('button'));
    assert.equal(controller.countLabelTarget.textContent, 'No unread notification');
});

test('archiving moves the focus to the next notification, then the one before, then the bell', async () => {
    const items = [item('a'), item('b'), item('c')];
    const { controller, button, root } = bell([...items], json({ unread: 2 }), json({ unread: 1 }), json({ unread: 0 }));

    const archive = async (each) => {
        form(each, '/archive').querySelector('button').focus();
        await send(controller, form(each, '/archive'));
    };

    await archive(items[1]);
    assert.equal(page.activeElement, form(items[2], '/archive').querySelector('button'));
    await archive(items[2]);
    assert.equal(page.activeElement, form(items[0], '/archive').querySelector('button'));
    await archive(items[0]);
    assert.equal(page.activeElement, button);
    assert.deepEqual(root.querySelectorAll('[data-notification-id]'), []);
});

test('a refusal, a lost connection or a page that is no JSON is said, and changes nothing', async () => {
    const html = {
        ok: true,
        status: 200,
        json: async () => {
            throw new SyntaxError('Unexpected token <');
        },
    };

    for (const answer of [{ ok: false, status: 403 }, { ok: false, status: 500 }, new TypeError('Failed to fetch'), html, json(null)]) {
        const first = item('a');
        const { controller, said } = bell([first], answer, answer);
        form(first, '/read').querySelector('button').focus();

        await send(controller, form(first, '/read'));
        await send(controller, form(first, '/read'));

        assert.deepEqual(said, ['', 'Failed.', '', 'Failed.']);
        assert.equal(first.classes.has(UNREAD), true);
        assert.equal(page.activeElement, form(first, '/read').querySelector('button'));
        assert.equal(controller.countTarget.textContent, '3');
        assert.equal(controller.countLabelTarget.textContent, '3 unread notifications');
    }
});

test('an update of the hub changes the count and its label', () => {
    const { controller } = bell([]);

    for (const [unread, label] of [
        [0, 'No unread notification'],
        [1, 'Unread: 1'],
        [12, 'Unread: 12'],
    ]) {
        controller.receive(JSON.stringify({ unread }));

        assert.equal(controller.countTarget.textContent, String(unread));
        assert.equal(controller.countTarget.hidden, 0 === unread);
        assert.equal(controller.countLabelTarget.textContent, label);
    }
});

test('a bell of the application without the targets or the texts of the bundle still works', async () => {
    const first = item('a');
    const { controller } = bell([first], json({ unread: 0 }), new TypeError('Failed to fetch'));
    Object.assign(controller, { hasButtonTarget: false, hasCountTarget: false, hasStatusTarget: false, config: {} });
    form(first, '/archive').querySelector('button').focus();

    await send(controller, form(first, '/read'));
    await send(controller, form(first, '/archive'));

    assert.equal(form(first, '/read'), null);
    assert.equal(controller.countLabelTarget.textContent, '3 unread notifications');
});
