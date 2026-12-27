// The way from the preview to the form, under Node's test runner:
// `node --import ./tests/js/register.mjs --test tests/js`.

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { controlOf, fieldsIn, focusControl, labelOf, placeAround } from '../../assets/src/lib/fields.js';

const control = (name, { type = 'text', disabled = false, ...rest } = {}) => ({
    name,
    type,
    matches: (selector) => ':disabled' === selector && disabled,
    closest: () => null,
    getAttribute: () => null,
    ...rest,
});
const form = (...elements) => ({ elements });

test('a field is found by its name, else the first under it', () => {
    const title = control('article[title]');
    const year = control('article[date][year]');
    const month = control('article[date][month]');
    const tag = control('article[tags][]', { type: 'checkbox' });
    const all = form(control(''), title, year, month, tag);

    assert.equal(controlOf(all, 'article[title]'), title);
    assert.equal(controlOf(all, 'article[date]'), year);
    assert.equal(controlOf(all, 'article[date][month]'), month);
    assert.equal(controlOf(all, 'article[tags]'), tag);
    assert.equal(controlOf(all, 'article[tit'), null);
    assert.equal(controlOf(form(year, control('article[date]')), 'article[date]').name, 'article[date]');
});

test('a hidden or disabled field cannot take the focus', () => {
    const shown = control('a[c]');

    assert.equal(controlOf(form(control('a', { type: 'hidden' })), 'a'), null);
    assert.equal(controlOf(form(control('a', { disabled: true })), 'a'), null);
    assert.equal(controlOf(form(control('a[b]', { type: 'hidden' }), shown), 'a'), shown);
});

test('a control is called as the form calls it', () => {
    const labels = [{ textContent: '  The\n title ' }];

    assert.equal(labelOf(control('a', { labels })), 'The title');
    assert.equal(labelOf(control('a', { labels: [], getAttribute: () => 'Named' })), 'Named');
    assert.equal(labelOf(control('a[b]', { labels: [{ textContent: ' ' }] })), 'a[b]');
});

test('choices, and the parts of a field, are called by the legend of their own fieldset', () => {
    const labels = [{ textContent: 'One' }];
    const inSet = (...names) => ({
        labels,
        closest: (selector) =>
            'fieldset' === selector
                ? { elements: names.map((name) => ({ name })), querySelector: () => ({ textContent: ' Shown\n to ' }) }
                : null,
    });

    assert.equal(labelOf(control('a', { type: 'radio', ...inSet('a', '', 'a') })), 'Shown to');
    assert.equal(labelOf(control('a[]', { type: 'checkbox', ...inSet('a[]') }), 'a'), 'Shown to');
    assert.equal(labelOf(control('a[year]', inSet('a[year]', 'a[month]')), 'a'), 'Shown to');
    assert.equal(labelOf(control('a', { type: 'checkbox', ...inSet('a') })), 'One', 'one box is no group');
    assert.equal(labelOf(control('a', { type: 'radio', ...inSet('a', 'title') })), 'One', 'a legend of more');
});

test('without a fieldset, they are called by the label Symfony writes before them', () => {
    const group = (matches) => ({
        closest: (selector) =>
            '[id="article_date"]' === selector
                ? { previousElementSibling: { matches: () => matches, textContent: 'Date' } }
                : null,
    });

    assert.equal(labelOf(control('article[date][year]', group(true)), 'article[date]'), 'Date');
    assert.equal(labelOf(control('article[date][year]', group(false)), 'article[date]'), 'article[date]');
    assert.equal(labelOf(control('article[date][year]'), 'article[date]'), 'article[date]');
});

test('the nearest marked element says the place', () => {
    const marked = { dataset: { previewField: 'a', previewBlock: '7' } };
    const element = { closest: () => marked };

    assert.deepEqual(placeAround(element), { field: 'a', block: '7' });
    assert.deepEqual(placeAround({ parentElement: element }), { field: 'a', block: '7' }, 'a text node');
    assert.deepEqual(placeAround({ closest: () => ({ dataset: {} }) }), { field: null, block: null });
    assert.equal(placeAround({ closest: () => null }), null);
    assert.equal(placeAround({ parentElement: null }), null, 'the document');
    assert.equal(placeAround(null), null);
});

test('each field of the page is listed once, a hundred at most', () => {
    const page = (names) => ({ querySelectorAll: () => names.map((name) => ({ dataset: { previewField: name } })) });

    assert.deepEqual(fieldsIn(page(['b', 'a', 'b'])), ['b', 'a']);
    assert.equal(fieldsIn(page(Array.from({ length: 150 }, (_, number) => `a[${number}]`))).length, 100);
});

test('the closed sections around a field open before it takes the focus', () => {
    const outer = { open: false, parentElement: { closest: () => null } };
    const inner = { open: false, parentElement: { closest: () => outer } };
    const ownerDocument = { activeElement: null };
    const field = {
        ownerDocument,
        closest: () => inner,
        focus() {
            assert.deepEqual([inner.open, outer.open], [true, true]);
            ownerDocument.activeElement = field;
        },
    };

    assert.equal(focusControl(field), true);
    assert.equal(focusControl(null), false);
    assert.equal(focusControl({ ownerDocument, closest: () => null, focus() {} }), false);
});
