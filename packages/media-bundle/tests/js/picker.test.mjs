// The picker controller, under Node's test runner, with the page stood for by the little it touches.

import assert from 'node:assert/strict';
import { afterEach, beforeEach, test } from 'node:test';

import PickerController from '../../assets/src/picker_controller.js';

const LISTING = '<div class="phil-media-picker"></div>';

beforeEach(() => {
    globalThis.document = {
        createElement: (tag) => ({
            tag,
            attributes: {},
            setAttribute(name, value) {
                this.attributes[name] = value;
            },
        }),
    };
});

afterEach(() => {
    delete globalThis.document;
    delete globalThis.fetch;
});

function picker(answer) {
    const controller = new PickerController();
    controller.urlValue = '/admin/media?picker=1';
    controller.opened = 0;
    controller.dialogTarget = {
        showModal: () => {
            controller.opened += 1;
        },
    };
    controller.bodyTarget = {
        innerHTML: LISTING,
        contains: () => true,
        replaceChildren(...children) {
            this.innerHTML = '';
            this.children = children;
        },
    };
    globalThis.fetch = async () => {
        if (answer instanceof Error) {
            throw answer;
        }

        return { ok: true, redirected: false, status: 200, text: async () => '', ...answer };
    };

    return controller;
}

function assertMessage(controller) {
    assert.equal(controller.bodyTarget.innerHTML, '');
    assert.equal(controller.bodyTarget.children.length, 1);
    const [message] = controller.bodyTarget.children;
    assert.deepEqual([message.tag, message.className, message.attributes], ['p', 'phil-media-error', { role: 'alert' }]);
    assert.match(message.textContent, /^The files could not be listed\./);
}

test('the listing is shown in the dialog', async () => {
    const controller = picker({ text: async () => '<div>two files</div>' });
    await controller.open();

    assert.equal(controller.bodyTarget.innerHTML, '<div>two files</div>');
    assert.equal(controller.opened, 1);
});

for (const [name, answer] of Object.entries({
    'an error page': { ok: false, status: 500, text: async () => '<h1>Error</h1>' },
    'an access refused': { ok: false, status: 403, text: async () => '<h1>Forbidden</h1>' },
    'a sign-in page reached by a redirect': { redirected: true, text: async () => '<form>Password</form>' },
    'a network that fails': new TypeError('Failed to fetch'),
    'an answer cut short': {
        text: async () => {
            throw new TypeError('terminated');
        },
    },
})) {
    test(`${name} is no listing: the dialog opens on a message`, async () => {
        const controller = picker(answer);
        await controller.open();

        assertMessage(controller);
        assert.equal(controller.opened, 1);
    });
}

test('a collection that cannot be read leaves a message too', async () => {
    const controller = picker({ ok: false, status: 404 });
    let prevented = false;
    const link = { href: '/admin/media?picker=1&collection=x' };
    await controller.follow({
        target: { closest: () => link },
        preventDefault: () => {
            prevented = true;
        },
    });

    assert.equal(prevented, true);
    assertMessage(controller);
});
