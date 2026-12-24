import assert from 'node:assert/strict';
import { test } from 'node:test';
import { action, moved } from '../../assets/listbox_core.js';

test('list box: what the keys ask for', () => {
    assert.deepEqual(
        ['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter', 'Tab', 'Escape', 'a', 'ArrowLeft'].map((key) => action(key)),
        ['next', 'previous', 'first', 'last', 'choose', 'choose', 'close', null, null],
    );
});

test('list box: the moves go around', () => {
    assert.equal(moved('next', 0, 3), 1);
    assert.equal(moved('next', 2, 3), 0);
    assert.equal(moved('previous', 2, 3), 1);
    assert.equal(moved('previous', 0, 3), 2);
    assert.equal(moved('first', 2, 3), 0);
    assert.equal(moved('last', 0, 3), 2);
    assert.equal(moved('choose', 1, 3), 1);
});

test('list box: no option yet, one alone, none, or a list that shrank', () => {
    assert.equal(moved('next', -1, 3), 0);
    assert.equal(moved('previous', -1, 3), 2);
    assert.equal(moved('next', 0, 1), 0);
    assert.equal(moved('previous', 0, 1), 0);
    assert.equal(moved('next', 0, 0), -1);
    assert.equal(moved('last', -1, 0), -1);
    assert.equal(moved('next', 7, 3), 0);
    assert.equal(moved('previous', 7, 3), 2);
    assert.equal(moved(null, 7, 3), 2);
});
