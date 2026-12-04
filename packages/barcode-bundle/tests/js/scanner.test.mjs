// The scanner field's controller and what it does with a code, under Node's test runner, Stimulus resolved to a stub
// by `register.mjs`: `node --import ./tests/js/register.mjs --test tests/js`.
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { announcement, formats, GROUP_SEPARATOR, MAX_LENGTH, normalize, symbology } from '../../assets/src/scanner.js';
import ScannerController from '../../assets/src/scanner_controller.js';

test('the prefix is taken off, the stand-in made the group separator, the spaces around dropped', () => {
    assert.equal(normalize('@4006381333931', { prefix: '@' }), '4006381333931');
    assert.equal(normalize('4006381333931@', { prefix: '@' }), '4006381333931@');
    assert.equal(normalize('10A~21B', { groupSeparator: '~' }), `10A${GROUP_SEPARATOR}21B`);
    assert.equal(normalize('10A^]21B^]', { groupSeparator: '^]' }), `10A${GROUP_SEPARATOR}21B${GROUP_SEPARATOR}`);
    assert.equal(normalize(' \t4006381333931\r\n'), '4006381333931');
    assert.equal(normalize('10A~21B'), '10A~21B');
    assert.equal(normalize('10A~21B', {}), '10A~21B');
});

test('nothing left, or too much, is no code', () => {
    assert.equal(normalize(''), null);
    assert.equal(normalize('@', { prefix: '@' }), null);
    assert.equal(normalize('  '), null);
    assert.equal(normalize('1'.repeat(MAX_LENGTH)), '1'.repeat(512));
    assert.equal(normalize('1'.repeat(MAX_LENGTH + 1)), null);
});

test('the formats asked for are those both the detector and the application read', () => {
    assert.deepEqual(formats(['qr_code', 'aztec', 'ean_13', 'codabar', 'upc_e']), ['ean_13', 'upc_e', 'qr_code']);
    assert.deepEqual(formats(['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'qr_code', 'data_matrix']), ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'qr_code', 'data_matrix']);
    assert.deepEqual(formats([]), []);
    assert.deepEqual(formats(['toString', 'constructor']), []);
});

test('a detected format reads as a symbology of phil/barcode, a two-dimensional one as none', () => {
    assert.equal(symbology('ean_13'), 'ean13');
    assert.equal(symbology('ean_8'), 'ean8');
    assert.equal(symbology('upc_a'), 'upca');
    assert.equal(symbology('upc_e'), 'upce');
    assert.equal(symbology('code_128'), 'code128');
    assert.equal(symbology('qr_code'), null);
    assert.equal(symbology('data_matrix'), null);
    assert.equal(symbology('aztec'), null);
    assert.equal(symbology('toString'), null);
});

test('the announcement names the code, its separators as spaces', () => {
    assert.equal(announcement('Code read: %code%', '4006381333931'), 'Code read: 4006381333931');
    assert.equal(announcement('%code% / %code%', `10A${GROUP_SEPARATOR}21B`), '10A 21B / 10A 21B');
    assert.equal(announcement('Read.', '1'), 'Read.');
});

class Node {
    constructor(tagName = 'DIV', document = null) {
        Object.assign(this, { tagName, ownerDocument: document, attributes: {}, hidden: false, textContent: '', className: '', value: '', muted: false, srcObject: null });
    }

    setAttribute(name, value) {
        this.attributes[name] = value;
    }

    getAttribute(name) {
        return this.attributes[name] ?? null;
    }

    after(node) {
        this.next = node;
    }

    remove() {
        this.removed = true;
    }

    focus() {
        this.focused = true;
    }

    async play() {
        this.playing = true;
    }
}

function page({ detector = null, camera = true, media = true } = {}) {
    const timers = [];
    const window = {
        setTimeout: (callback) => {
            timers.push(callback);

            return timers.length;
        },
        clearTimeout: (id) => {
            timers[id - 1] = null;
        },
        navigator: media ? { mediaDevices: { getUserMedia: async (constraints) => camera ? stream(constraints) : Promise.reject(new Error('denied')) } } : {},
    };

    if (detector !== null) {
        window.BarcodeDetector = detector;
    }

    const document = { defaultView: window, createElement: (tag) => new Node(tag.toUpperCase(), document) };

    return { window, document, timers };
}

function stream(constraints) {
    const tracks = [{ stopped: false, stop() { this.stopped = true; } }];

    return { constraints, tracks, getTracks: () => tracks };
}

function detectorOf(supported, results) {
    return class {
        static async getSupportedFormats() {
            return supported;
        }

        constructor(options) {
            this.options = options;
            this.constructor.made = this;
        }

        async detect() {
            const next = results.shift();

            if (next instanceof Error) {
                throw next;
            }

            return next ?? [];
        }
    };
}

function controller(document, values = {}) {
    const instance = new ScannerController();
    const element = new Node('DIV', document);
    const input = new Node('INPUT', document);
    const camera = new Node('BUTTON', document);
    camera.hidden = true;
    const status = new Node('P', document);
    let sent = 0;
    input.form = { requestSubmit: () => sent++ };
    Object.assign(instance, {
        element,
        inputTarget: input,
        cameraTarget: camera,
        statusTarget: status,
        hasCameraTarget: true,
        hasStatusTarget: true,
        prefixValue: '',
        groupSeparatorValue: '',
        suffixKeyValue: 'Enter',
        cameraValue: true,
        submitValue: false,
        announcementValue: 'Code read: %code%',
        cameraErrorValue: 'No camera.',
        startLabelValue: 'Scan with the camera',
        stopLabelValue: 'Stop the camera',
        ...values,
    });

    return { instance, input, camera, status, sent: () => sent };
}

function key(name, composing = false) {
    return { key: name, isComposing: composing, prevented: false, preventDefault() { this.prevented = true; } };
}

test('a code typed and its suffix key is read, put in the field, announced and dispatched', async () => {
    const { document } = page();
    const { instance, input, status, sent } = controller(document, { prefixValue: '@', groupSeparatorValue: '~' });
    await instance.connect();
    input.value = '@10A~21B';
    const enter = key('Enter');

    instance.key(enter);

    assert.equal(enter.prevented, true);
    assert.equal(input.value, `10A${GROUP_SEPARATOR}21B`);
    assert.equal(status.textContent, 'Code read: 10A 21B');
    assert.deepEqual(instance.dispatched, [['scanned', { code: `10A${GROUP_SEPARATOR}21B`, source: 'keyboard', symbology: null }]]);
    assert.equal(sent(), 0);
});

test('other keys, and the suffix key while composing, are left to the field', () => {
    const { document } = page();
    const { instance, input } = controller(document);
    input.value = '123';

    for (const event of [key('a'), key('Tab'), key('Enter', true)]) {
        instance.key(event);
        assert.equal(event.prevented, false);
    }

    assert.deepEqual(instance.dispatched, []);
});

test('the suffix key may be Tab, and the form is sent when asked', () => {
    const { document } = page();
    const { instance, input, sent } = controller(document, { suffixKeyValue: 'Tab', submitValue: true });
    input.value = '4006381333931';

    instance.key(key('Tab'));

    assert.equal(sent(), 1);
    input.form = null;
    instance.key(key('Tab'));
    assert.equal(instance.dispatched.length, 2);
});

test('an empty field reads nothing', () => {
    const { document } = page();
    const { instance, input, status } = controller(document);
    input.value = '   ';

    instance.key(key('Enter'));

    assert.deepEqual(instance.dispatched, []);
    assert.equal(status.textContent, '');
});

test('without a live region the code is still read', () => {
    const { document } = page();
    const { instance, input } = controller(document, { hasStatusTarget: false });
    input.value = '1';

    instance.key(key('Enter'));

    assert.equal(instance.dispatched.length, 1);
});

test('the camera button stays hidden without the detector, a camera, the setting or a format', async () => {
    const detector = detectorOf(['ean_13'], []);

    for (const [options, values] of [
        [{}, {}],
        [{ detector, media: false }, {}],
        [{ detector }, { cameraValue: false }],
        [{ detector }, { hasCameraTarget: false }],
        [{ detector: detectorOf(['aztec'], []) }, {}],
    ]) {
        const { document } = page(options);
        const { instance, camera } = controller(document, values);
        await instance.connect();

        assert.equal(camera.hidden, true);
        assert.equal(instance.detector, null);
        await instance.start();
        assert.equal(instance.stream, null);
    }
});

test('a detector that fails to list its formats dispatches failed', async () => {
    const broken = class {
        static async getSupportedFormats() {
            throw new Error('no');
        }
    };
    const { document } = page({ detector: broken });
    const { instance, camera } = controller(document);

    await instance.connect();

    assert.equal(camera.hidden, true);
    assert.equal(instance.dispatched[0][0], 'failed');
});

test('the camera films until a code is seen, then stops and reads it', async () => {
    const results = [[], new Error('blurred'), [{ rawValue: '4006381333931', format: 'ean_13' }]];
    const detector = detectorOf(['ean_13', 'qr_code'], results);
    const { document, timers } = page({ detector });
    const { instance, input, camera, status } = controller(document);

    await instance.connect();
    assert.equal(camera.hidden, false);
    assert.deepEqual(detector.made.options, { formats: ['ean_13', 'qr_code'] });

    await instance.toggle();
    const video = instance.film;
    assert.equal(video.tagName, 'VIDEO');
    assert.equal(camera.next, video);
    assert.equal(video.hidden, false);
    assert.equal(video.playing, true);
    assert.equal(video.muted, true);
    assert.equal(video.getAttribute('aria-hidden'), 'true');
    assert.equal(video.getAttribute('playsinline'), '');
    assert.equal(video.className, 'phil-barcode-scanner-video');
    assert.deepEqual(instance.stream.constraints, { video: { facingMode: 'environment' }, audio: false });
    assert.equal(camera.textContent, 'Stop the camera');
    assert.equal(camera.getAttribute('aria-pressed'), 'true');

    await timers.at(-1)();
    assert.equal(instance.stream !== null, true);
    await timers.at(-1)();
    assert.equal(instance.dispatched.at(-1)[0], 'failed');
    const tracks = instance.stream.tracks;
    await timers.at(-1)();

    assert.equal(instance.stream, null);
    assert.equal(tracks[0].stopped, true);
    assert.equal(video.hidden, true);
    assert.equal(video.srcObject, null);
    assert.equal(camera.textContent, 'Scan with the camera');
    assert.equal(camera.getAttribute('aria-pressed'), 'false');
    assert.equal(input.value, '4006381333931');
    assert.equal(input.focused, true);
    assert.equal(status.textContent, 'Code read: 4006381333931');
    assert.deepEqual(instance.dispatched.at(-1), ['scanned', { code: '4006381333931', source: 'camera', symbology: 'ean13' }]);
});

test('the button again, or Escape, stops the camera and gives the focus back', async () => {
    const detector = detectorOf(['ean_13'], []);
    const { document, timers } = page({ detector });
    const { instance, input } = controller(document);
    await instance.connect();

    await instance.start();
    await instance.start();
    const film = instance.film;
    instance.toggle();
    assert.equal(instance.stream, null);
    assert.equal(input.focused, true);
    assert.equal(timers.at(-1), null);

    await instance.start();
    assert.equal(instance.film, film);
    const other = key('a');
    instance.escape(other);
    assert.equal(other.prevented, false);
    const escape = key('Escape');
    instance.escape(escape);
    assert.equal(escape.prevented, true);
    assert.equal(instance.stream, null);
    const late = key('Escape');
    instance.escape(late);
    assert.equal(late.prevented, false);

    instance.disconnect();
    assert.equal(film.removed, true);
    assert.equal(instance.film, null);
    instance.disconnect();
});

test('a look after the camera stopped does nothing', async () => {
    const detector = detectorOf(['ean_13'], [[{ rawValue: '1', format: 'ean_13' }]]);
    const { document, timers } = page({ detector });
    const { instance } = controller(document);
    await instance.connect();
    await instance.start();
    const look = timers.at(-1);
    instance.stop();

    await look();

    assert.deepEqual(instance.dispatched, []);
});

test('a camera refused is announced and dispatched', async () => {
    const detector = detectorOf(['ean_13'], []);
    const { document } = page({ detector, camera: false });
    const { instance, status } = controller(document);
    await instance.connect();

    await instance.start();

    assert.equal(instance.stream, null);
    assert.equal(status.textContent, 'No camera.');
    assert.equal(instance.dispatched.at(-1)[0], 'failed');
});
