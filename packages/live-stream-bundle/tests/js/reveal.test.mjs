// The steps of the facade controller under Node's test runner: `node --test tests/js` from the package.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { offer, reveal } from '../../assets/src/reveal.js';

test('the button shows once the script runs', () => {
    const button = { hidden: true };

    offer(button);

    assert.equal(button.hidden, false);
});

test('the player replaces the facade, cloned from the template with its children', () => {
    const player = { tag: 'iframe' };
    let deep = null;
    const template = {
        content: {
            cloneNode(withChildren) {
                deep = withChildren;

                return player;
            },
        },
    };
    let children = null;
    const element = {
        replaceChildren(...nodes) {
            children = nodes;
        },
    };

    reveal(element, template);

    assert.equal(deep, true);
    assert.deepEqual(children, [player]);
});
