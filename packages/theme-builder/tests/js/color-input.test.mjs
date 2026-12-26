// The colour field, under Node's test runner, Stimulus resolved to a stub by `register.mjs`.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import ColorInputController from '../../assets/src/color-input_controller.js';

class Field {
    constructor(value = '') {
        Object.assign(this, { value, attributes: new Map(), hidden: true, name: '', textContent: '' });
    }

    get valueAsNumber() {
        return Number(this.value);
    }

    set valueAsNumber(number) {
        this.value = String(number);
    }

    setAttribute(name, value) {
        this.attributes.set(name, value);
    }

    removeAttribute(name) {
        this.attributes.delete(name);
        if (name === 'name') {
            this.name = '';
        }
    }
}

function connected(text) {
    const controller = new ColorInputController();
    const well = new Field('#000000');
    well.name = 'brand';
    Object.assign(controller, {
        nameValue: 'brand',
        huesValue: ['pink', 'red', 'orange', 'yellow', 'green', 'teal', 'blue', 'purple'],
        messagesValue: { grey: 'grey', hue: '%value% degrees, %name%', lightness: '%value%%', unreadable: 'no colour', outside: 'outside', wide: 'wide' },
        wellTarget: well,
        panelTarget: new Field(),
        textTarget: new Field(text),
        lightnessTarget: new Field(),
        chromaTarget: new Field(),
        hueTarget: new Field(),
        problemTarget: new Field(),
    });
    controller.connect();

    return controller;
}

test('the text takes the name of the field from the well, and gives it back', () => {
    const controller = connected('oklch(0.6280 0.2577 29.23)');

    assert.equal(controller.panelTarget.hidden, false);
    assert.deepEqual([controller.wellTarget.name, controller.textTarget.name], ['', 'brand']);
    assert.equal(controller.wellTarget.value, '#ff0000');

    controller.textTarget.value = '#00ff00';
    controller.disconnect();
    assert.equal(controller.panelTarget.hidden, true);
    assert.deepEqual([controller.wellTarget.name, controller.textTarget.name], ['brand', '']);
    assert.equal(controller.wellTarget.value, '#00ff00');
});

test('the sliders follow the text and say their value in words', () => {
    const controller = connected('#1a5fb4');

    assert.equal(controller.lightnessTarget.attributes.get('aria-valuetext'), '49%');
    assert.equal(controller.chromaTarget.attributes.get('aria-valuetext'), '0.151');
    assert.equal(controller.hueTarget.attributes.get('aria-valuetext'), '256 degrees, blue');

    controller.textTarget.value = '#808080';
    controller.type();
    assert.equal(controller.hueTarget.attributes.get('aria-valuetext'), '0 degrees, grey');
    assert.equal(controller.textTarget.value, '#808080');
});

test('a slider and the well write the text', () => {
    const controller = connected('#1a5fb4');
    controller.lightnessTarget.value = '0.7';
    controller.chromaTarget.value = '0.1';
    controller.hueTarget.value = '360';
    controller.slide();
    assert.equal(controller.textTarget.value, 'oklch(0.7000 0.1000 0.00)');

    controller.wellTarget.value = '#ff0000';
    controller.pick();
    assert.equal(controller.textTarget.value, 'oklch(0.6280 0.2577 29.23)');
    assert.equal(controller.hueTarget.value.slice(0, 5), '29.23');
});

test('a colour that cannot be read or shown is said, and unsaid', () => {
    const controller = connected('#1a5fb4');
    const typed = (text) => {
        controller.textTarget.value = text;
        controller.type();

        return [controller.problemTarget.textContent, controller.textTarget.attributes.has('aria-invalid')];
    };

    assert.deepEqual(typed('re'), ['no colour', true]);
    assert.deepEqual(typed('oklch(0.65 0.26 29)'), ['wide', true]);
    assert.deepEqual(typed('oklch(0.5 0.4 250)'), ['outside', true]);
    assert.deepEqual(typed('#fff'), ['', false]);
});

test('what the server said of a colour stays until another is typed', () => {
    const controller = new ColorInputController();
    const problem = new Field();
    problem.textContent = 'translucent';
    Object.assign(controller, { nameValue: 'brand', wellTarget: new Field(), panelTarget: new Field(), textTarget: new Field('oklch(0.5 0 0 / 0.5)'), problemTarget: problem });
    controller.connect();

    assert.equal(problem.textContent, 'translucent');
});
