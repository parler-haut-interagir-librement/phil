import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import ErrorSummaryController from '../../error-summary/assets/controllers/error_summary_controller.js';
import { caption } from '../../error-summary/assets/controllers/error_summary_core.js';
import { browser, FakeElement, stimulate } from './fake.mjs';

beforeEach(() => {
    browser();
    FakeElement.focused = null;
});

/** A control: in a fieldset with a legend, with labels, or alone. */
const control = ({ legend = null, labels } = {}) => {
    const element = new FakeElement();
    element.calls = [];
    element.closest = (selector) => (selector === 'fieldset' && legend !== null ? { querySelector: (inner) => (inner === 'legend' ? legend : null) } : null);
    element.labels = labels;
    element.scrollIntoView = (options) => element.calls.push(['scrollIntoView', options]);

    return element;
};

const scrollable = () => {
    const element = new FakeElement();
    element.scrollIntoView = (options) => element.calls.push(['scrollIntoView', options]);

    return element;
};

const toTheTop = ['scrollIntoView', { behavior: 'instant' }];
const ifHidden = ['scrollIntoView', { behavior: 'instant', block: 'nearest', inline: 'nearest' }];

const click = (hash) => ({
    currentTarget: { hash },
    prevented: false,
    preventDefault() {
        this.prevented = true;
    },
});

const summary = (focus = true) => stimulate(ErrorSummaryController, { values: { focus } });

test('error summary: takes the focus once shown, unless told not to', () => {
    const shown = summary();
    shown.connect();
    assert.equal(FakeElement.focused, shown.element);

    FakeElement.focused = null;
    summary(false).connect();
    assert.equal(FakeElement.focused, null);
});

test('error summary: the caption of a control is the legend of its set, else its first label, else nothing', () => {
    const legend = new FakeElement();
    const label = new FakeElement();
    assert.equal(caption(control({ legend, labels: [label] })), legend);
    assert.equal(caption(control({ labels: [label, new FakeElement()] })), label);
    assert.equal(caption(control({ labels: [] })), null);
    assert.equal(caption(control()), null);
});

test('error summary: a link scrolls the legend into view, then the radio if it is still hidden, and focuses it', () => {
    const legend = scrollable();
    const radio = control({ legend, labels: [scrollable()] });
    const asked = [];
    globalThis.document.getElementById = (id) => (asked.push(id), radio);
    const event = click('#plan%20monthly');

    summary().follow(event);

    assert.deepEqual(asked, ['plan monthly']);
    assert.equal(event.prevented, true);
    assert.deepEqual(legend.calls, [toTheTop]);
    assert.deepEqual(radio.calls, [ifHidden, ['focus', { preventScroll: true }]]);
    assert.equal(FakeElement.focused, radio);
});

test('error summary: a control without caption scrolls itself into view', () => {
    const input = control({ labels: [] });
    globalThis.document.getElementById = () => input;

    summary().follow(click('#email'));

    assert.deepEqual(input.calls, [toTheTop, ifHidden, ['focus', { preventScroll: true }]]);
});

test('error summary: a link to no control is left to the browser', () => {
    globalThis.document.getElementById = () => null;
    const event = click('#gone');

    summary().follow(event);

    assert.equal(event.prevented, false);
    assert.equal(FakeElement.focused, null);
});
