// The cores whose decisions were in the body of their controller: the limits the tests of the controllers do not reach.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { position } from '../../before-after/assets/controllers/before_after_core.js';
import { textOf } from '../../copy-button/assets/controllers/copy_button_core.js';
import { allowed, clamp, destination, edge, iso, parse } from '../../date-picker/assets/controllers/date_picker_core.js';
import * as dialog from '../../dialog/assets/controllers/dialog_core.js';
import * as menu from '../../dropdown-menu/assets/controllers/dropdown_menu_core.js';
import { targetOf } from '../../error-summary/assets/controllers/error_summary_core.js';
import { sifted } from '../../file-input/assets/controllers/file_input_core.js';
import * as lightbox from '../../lightbox/assets/controllers/lightbox_core.js';
import { stepped } from '../../number-input/assets/controllers/number_input_core.js';
import { yields } from '../../popover/assets/controllers/popover_core.js';
import { beside } from '../../tag/assets/controllers/tag_core.js';
import { choice } from '../../theme-switcher/assets/controllers/theme_switcher_core.js';
import { dismisses } from '../../tooltip/assets/controllers/tooltip_core.js';
import * as tree from '../../tree/assets/controllers/tree_core.js';
import { FakeNumber } from './fake_number.mjs';

test('menu: the keys, the side arrows mirrored right to left', () => {
    const asked = (key, options, held = {}) => menu.action({ key, ...held }, options);

    assert.deepEqual(
        ['ArrowDown', 'ArrowUp', 'Home', 'End', 'ArrowRight', 'ArrowLeft', 'Escape', 'Enter', ' ', 'Tab', 'a', 'F1'].map((key) => asked(key)),
        ['next', 'previous', 'first', 'last', 'open', 'close', 'close', 'choose', 'choose', 'leave', 'search', null],
    );
    assert.equal(asked('ArrowRight', { rtl: true }), 'close');
    assert.equal(asked('ArrowLeft', { rtl: true }), 'open');
});

test('menu: a letter held with a modifier is a shortcut, an arrow still moves', () => {
    for (const modifier of ['ctrlKey', 'metaKey', 'altKey']) {
        assert.equal(menu.action({ key: 'a', [modifier]: true }), null);
        assert.equal(menu.action({ key: 'ArrowDown', [modifier]: true }), 'next');
    }
});

test('menu: the moves go around, from no item too, and nowhere in an empty menu', () => {
    assert.equal(menu.moved('next', 2, 3), 0);
    assert.equal(menu.moved('previous', 0, 3), 2);
    assert.equal(menu.moved('previous', 2, 3), 1);
    assert.equal(menu.moved('next', -1, 3), 0);
    assert.equal(menu.moved('previous', -1, 3), 2);
    assert.equal(menu.moved('first', 2, 3), 0);
    assert.equal(menu.moved('last', 0, 3), 2);
    assert.equal(menu.moved('leave', 0, 3), -1);

    for (const asked of ['next', 'previous', 'first', 'last']) {
        assert.equal(menu.moved(asked, -1, 0), -1);
    }
});

test('menu: the search takes the first item, whatever the current one', () => {
    assert.equal(menu.found([' Cut ', 'Copy', 'Crop'], 'c'), 0);
    assert.equal(menu.found(['Cut', 'Copy', 'Crop'], 'co'), 1);
    assert.equal(menu.found(['Cut'], 'z'), -1);
    assert.equal(menu.found([], 'c'), -1);
});

test('tree: the keys, the side arrows mirrored right to left', () => {
    assert.deepEqual(
        ['ArrowDown', 'ArrowUp', 'Home', 'End', 'ArrowRight', 'ArrowLeft', 'Enter', ' ', 'a', 'Tab', 'Escape'].map((key) => tree.action(key)),
        ['next', 'previous', 'first', 'last', 'open', 'close', 'choose', 'choose', 'search', null, null],
    );
    assert.equal(tree.action('ArrowRight', { rtl: true }), 'close');
    assert.equal(tree.action('ArrowLeft', { rtl: true }), 'open');
});

test('tree: the moves stop at the ends', () => {
    assert.equal(tree.moved('next', 0, 3), 1);
    assert.equal(tree.moved('next', 2, 3), -1);
    assert.equal(tree.moved('previous', 0, 3), -1);
    assert.equal(tree.moved('previous', 2, 3), 1);
    assert.equal(tree.moved('first', 2, 3), 0);
    assert.equal(tree.moved('last', 0, 3), 2);
    assert.equal(tree.moved('next', -1, 3), 0);
    assert.equal(tree.moved('first', -1, 0), -1);
    assert.equal(tree.moved('last', -1, 0), -1);
});

test('tree: the search starts after the current item and goes around', () => {
    const names = ['Alpha', ' Beta ', 'Arc'];

    assert.equal(tree.found(names, 'a', 0), 2);
    assert.equal(tree.found(names, 'a', 2), 0);
    assert.equal(tree.found(names, 'b', 1), 1, 'the current item comes last');
    assert.equal(tree.found(names, 'a', -1), 0);
    assert.equal(tree.found(names, 'z', 0), -1);
    assert.equal(tree.found([], 'a', -1), -1);
});

test('number input: a step from the value of the field, as the browser counts it', () => {
    const both = (field) => ['stepDown', 'stepUp'].map((method) => stepped(new FakeNumber(field), method));

    assert.deepEqual(both({ value: '0', min: '0', max: '3' }), [null, '1']);
    assert.deepEqual(both({ value: '3', min: '0', max: '3' }), ['2', null]);
    assert.deepEqual(both({ value: '9', min: '0', max: '3' }), ['3', null], 'beyond the limit');
    assert.deepEqual(both({ value: '24', min: '12', max: '30', step: '12' }), ['12', null], 'the limit is not a step');
    assert.deepEqual(both({ min: '1', max: '3' }), [null, '1'], 'an empty field');
    assert.deepEqual(both({}), ['-1', '1']);

    const typed = new FakeNumber({ value: '1', max: '9' });
    typed.value = '5';
    assert.equal(stepped(typed, 'stepUp'), '6', 'from the value typed, not from the first one');
    assert.equal(typed.value, '5', 'the field itself does not move');
});

test('number input: without a step, one more or one less, up to the limit', () => {
    const both = (field) => ['stepDown', 'stepUp'].map((method) => stepped(new FakeNumber({ step: 'any', ...field }), method));

    assert.deepEqual(both({ value: '2.5', min: '0', max: '9' }), ['1.5', '3.5']);
    assert.deepEqual(both({ value: '2.5', step: 'ANY' }), ['1.5', '3.5']);
    assert.deepEqual(both({ value: '0.5', min: '0', max: '1' }), ['0', '1']);
    assert.deepEqual(both({ value: '0', min: '0', max: '0' }), [null, null]);
    assert.deepEqual(both({ value: '9', min: '0', max: '3' }), ['3', null], 'beyond the highest');
    assert.deepEqual(both({ value: '-9', min: '0', max: '3' }), [null, '0'], 'beyond the lowest');
    assert.deepEqual(both({}), ['-1', '1'], 'an empty field counts from zero');
});

test('file input: one file alone is the first that fits, not the first given', () => {
    const file = (name, size = 1) => ({ name, type: '', size });
    const given = [file('a.exe'), file('b.png'), file('c.png', 9)];

    assert.deepEqual(sifted(given, { accept: '.png' }), [given[1]]);
    assert.deepEqual(sifted(given, { accept: '.png', multiple: true }), [given[1], given[2]]);
    assert.deepEqual(sifted(given, { accept: '.png', multiple: true, maxSize: 8 }), [given[1]]);
    assert.deepEqual(sifted(given, { multiple: true, maxSize: 9 }), given, 'a file of the largest size fits');
    assert.deepEqual(sifted([], { accept: '.png' }), []);
});

test('date picker: the ends of the week follow its first day', () => {
    const wednesday = parse('2026-12-23');
    const to = (key, options) => iso(destination(key, wednesday, options));

    assert.equal(to('Home'), '2026-12-20');
    assert.equal(to('End'), '2026-12-26');
    assert.equal(to('Home', { firstDay: 1 }), '2026-12-21');
    assert.equal(to('End', { firstDay: 1 }), '2026-12-27');
    assert.equal(to('Home', { firstDay: 6 }), '2026-12-19');
    assert.equal(to('ArrowLeft'), '2026-12-22');
    assert.equal(to('ArrowLeft', { rtl: true }), '2026-12-24');
    assert.equal(to('ArrowRight', { rtl: true }), '2026-12-22');
    assert.equal(to('ArrowUp'), '2026-12-16');
    assert.equal(to('ArrowDown'), '2026-12-30');
    assert.equal(destination('a', wednesday), null);
});

test('date picker: a month or a year away, on the last day of a shorter month', () => {
    assert.equal(iso(destination('PageUp', parse('2026-03-31'))), '2026-02-28');
    assert.equal(iso(destination('PageDown', parse('2026-03-31'))), '2026-04-30');
    assert.equal(iso(destination('PageUp', parse('2028-02-29'), { shift: true })), '2027-02-28');
    assert.equal(iso(destination('PageDown', parse('2026-03-31'), { shift: true })), '2027-03-31');
});

test('date picker: the bounds, each of which may be missing', () => {
    assert.equal(clamp(5), 5);
    assert.equal(clamp(5, { min: 6 }), 6);
    assert.equal(clamp(5, { max: 4 }), 4);
    assert.equal(clamp(-5, { min: 0 }), 0);
    assert.equal(allowed(5), true);
    assert.equal(allowed(5, { min: 5, max: 5 }), true);
    assert.equal(allowed(5, { min: 6 }), false);
    assert.equal(allowed(5, { max: 4 }), false);
    assert.equal(allowed(-1, { min: 0 }), false);
});

test('date picker: where a day stands in the range', () => {
    const range = { start: 2, end: 4 };

    assert.deepEqual([1, 2, 3, 4, 5].map((day) => edge(day, range)), [null, 'start', 'within', 'end', null]);
    assert.equal(edge(2, { start: 2, end: 2 }), 'start');
    assert.equal(edge(2, null), null);
});

test('popover: it closes for another of its group, not for itself', () => {
    const own = {};
    const other = { name: 'help', source: {} };

    assert.equal(yields({ open: true, name: 'help', source: own }, other), true);
    assert.equal(yields({ open: false, name: 'help', source: own }, other), false);
    assert.equal(yields({ open: true, name: 'user', source: own }, other), false);
    assert.equal(yields({ open: true, name: 'help', source: own }, { name: 'help', source: own }), false);
    assert.equal(yields({ open: true, name: '', source: own }, { name: '', source: {} }), false);
});

test('dialog and lightbox: the same decisions, each recipe installed without the other', () => {
    assert.deepEqual(Object.keys(dialog), Object.keys(lightbox));

    for (const [name, decide] of Object.entries(dialog)) {
        assert.equal(String(decide), String(lightbox[name]), name);
    }
});

test('the small cores', () => {
    assert.equal(position('40'), '40%');
    assert.equal(textOf({ value: '', textContent: 'label' }), '', 'an empty field gives nothing, not its text');
    assert.equal(textOf({ textContent: 'code' }), 'code');
    assert.equal(textOf(null), '');
    assert.equal(targetOf('#order%20name'), 'order name');
    assert.equal(targetOf(''), '');
    assert.equal(choice('dark'), 'dark');
    assert.equal(choice('sepia'), 'system');
    assert.equal(dismisses('Escape'), true);
    assert.equal(dismisses('Enter'), false);
    assert.equal(beside('next', 'previous'), 'next');
    assert.equal(beside(null, 'previous'), 'previous');
    assert.equal(beside(null, null), null);
    assert.equal(beside(undefined, undefined), null);
});
