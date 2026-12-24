import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import PreviewController from '../../preview/assets/controllers/preview_controller.js';
import { bounds, clamp, LEAST, widthAfter, widthDragged } from '../../preview/assets/controllers/preview_core.js';
import { browser, FakeElement, stimulate } from './fake.mjs';

const LIMITS = { min: 320, max: 1000 };
let observers;
let direction;

beforeEach(() => {
    browser();
    observers = [];
    direction = 'ltr';
    globalThis.getComputedStyle = () => ({ direction });
    globalThis.ResizeObserver = class {
        constructor(callback) {
            this.callback = callback;
            observers.push(this);
        }

        observe(target) {
            this.target = target;
        }

        disconnect() {
            this.disconnected = true;
        }
    };
});

test('preview core: the bounds, and a container narrower than a phone', () => {
    assert.equal(LEAST, 320);
    assert.deepEqual(bounds(1000), LIMITS);
    assert.deepEqual(bounds(280), { min: 280, max: 280 });
    assert.equal(clamp(100, LIMITS), 320);
    assert.equal(clamp(2000, LIMITS), 1000);
    assert.equal(clamp(500.4, LIMITS), 500);
});

test('preview core: the arrows by one step or four, mirrored right to left, Home and End', () => {
    assert.equal(widthAfter('ArrowRight', 500, LIMITS), 516);
    assert.equal(widthAfter('ArrowLeft', 500, LIMITS), 484);
    assert.equal(widthAfter('ArrowRight', 500, LIMITS, { shift: true }), 564);
    assert.equal(widthAfter('ArrowRight', 500, LIMITS, { rtl: true }), 484);
    assert.equal(widthAfter('ArrowLeft', 500, LIMITS, { rtl: true }), 516);
    assert.equal(widthAfter('ArrowLeft', 325, LIMITS), 320);
    assert.equal(widthAfter('Home', 500, LIMITS), 320);
    assert.equal(widthAfter('End', 500, LIMITS), 1000);
    assert.equal(widthAfter('Enter', 500, LIMITS), null);
});

test('preview core: a drag, mirrored right to left, within the bounds', () => {
    assert.equal(widthDragged(500, 100, 150, LIMITS), 550);
    assert.equal(widthDragged(500, 100, 150, LIMITS, true), 450);
    assert.equal(widthDragged(500, 100, -900, LIMITS), 320);
});

const preview = () => {
    const page = { documentElement: new FakeElement() };
    const stage = Object.assign(new FakeElement({ dataset: { theme: 'dark' } }), { clientWidth: 1024 });
    const frame = Object.assign(new FakeElement(), { contentDocument: page });
    const handle = Object.assign(new FakeElement(), { hidden: true, offsetWidth: 24, captured: [] });
    handle.setPointerCapture = (id) => handle.captured.push(id);
    const sizes = Object.assign(new FakeElement(), { hidden: true });
    const controller = stimulate(PreviewController, {
        targets: { stage: [stage], frame: [frame], handle: [handle], sizes: [sizes] },
        values: { widthLabel: '{width} pixels' },
    });
    controller.connect();

    return { controller, stage, frame, handle, sizes, page };
};

const key = (name, options = {}) => {
    const event = { key: name, prevented: false, ...options };
    event.preventDefault = () => {
        event.prevented = true;
    };

    return event;
};

test('preview: shows its handle and its buttons, and says the width', () => {
    const { controller, stage, frame, handle, sizes, page } = preview();
    assert.equal(handle.hidden, false);
    assert.equal(sizes.hidden, false);
    assert.equal(frame.style.inlineSize, '');
    assert.equal(handle.getAttribute('aria-valuenow'), '1000');
    assert.equal(handle.getAttribute('aria-valuemin'), '320');
    assert.equal(handle.getAttribute('aria-valuemax'), '1000');
    assert.equal(handle.getAttribute('aria-valuetext'), '1000 pixels');
    assert.equal(page.documentElement.dataset.theme, 'dark', 'a frame loaded before the controller');
    assert.equal(observers[0].target, stage);
    controller.disconnect();
    assert.equal(observers[0].disconnected, true);
});

test('preview: the buttons, then a stage that narrows and widens again', () => {
    const { controller, stage, frame, handle } = preview();
    controller.size({ params: { size: 768 } });
    assert.equal(frame.style.inlineSize, '768px');
    stage.clientWidth = 524;
    observers[0].callback();
    assert.equal(frame.style.inlineSize, '500px');
    assert.equal(handle.getAttribute('aria-valuemax'), '500');
    stage.clientWidth = 1024;
    observers[0].callback();
    assert.equal(frame.style.inlineSize, '768px', 'the width chosen comes back');
    controller.size({ params: { size: 0 } });
    assert.equal(frame.style.inlineSize, '');
    assert.equal(handle.getAttribute('aria-valuenow'), '1000');
});

test('preview: the keys, but not those of the browser', () => {
    const { controller, frame } = preview();
    const left = key('ArrowLeft', { shiftKey: true });
    controller.press(left);
    assert.equal(left.prevented, true);
    assert.equal(frame.style.inlineSize, '936px');
    const back = key('ArrowLeft', { altKey: true });
    controller.press(back);
    assert.equal(back.prevented, false);
    const tab = key('Tab');
    controller.press(tab);
    assert.equal(tab.prevented, false);
    assert.equal(frame.style.inlineSize, '936px');
    controller.press(key('End'));
    assert.equal(frame.style.inlineSize, '', 'the whole width follows the screen');
    direction = 'rtl';
    controller.press(key('ArrowRight'));
    assert.equal(frame.style.inlineSize, '984px');
});

test('preview: a drag holds the pointer and keeps the frame from taking it', () => {
    const { controller, frame, handle } = preview();
    controller.drag({ clientX: 10 });
    assert.equal(frame.style.inlineSize, '', 'nothing is grabbed yet');
    controller.grab({ button: 2, clientX: 1000, pointerId: 7 });
    assert.deepEqual(handle.captured, []);
    controller.grab({ button: 0, clientX: 1000, pointerId: 7 });
    assert.deepEqual(handle.captured, [7]);
    assert.equal(frame.style.pointerEvents, 'none');
    controller.drag({ clientX: 700 });
    assert.equal(frame.style.inlineSize, '700px');
    controller.drop();
    assert.equal(frame.style.pointerEvents, '');
    controller.drag({ clientX: 600 });
    assert.equal(frame.style.inlineSize, '700px');
});

test('preview: a page of another site keeps its scheme', () => {
    const { controller, frame, stage, page } = preview();
    stage.dataset.theme = 'light';
    controller.paint();
    assert.equal(page.documentElement.dataset.theme, 'light');
    frame.contentDocument = null;
    controller.paint();
});
