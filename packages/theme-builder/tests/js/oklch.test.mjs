// The colours of the page, under Node's test runner. The expected values are those of `ColorInput` in PHP: the script
// and the server read the same colour from the same text.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { format, gamut, hueIndex, parse, toHex } from '../../assets/src/lib/oklch.js';

test('a hexadecimal colour is read as the server reads it', () => {
    const expected = {
        '#ff0000': 'oklch(0.6280 0.2577 29.23)',
        ' #F00 ': 'oklch(0.6280 0.2577 29.23)',
        '#0000ff': 'oklch(0.4520 0.3132 264.05)',
        '#808080': 'oklch(0.5999 0.0000 0.00)',
        '#0a0a0a': 'oklch(0.1448 0.0000 0.00)',
        '#fff': 'oklch(1.0000 0.0000 0.00)',
        '#000000': 'oklch(0.0000 0.0000 0.00)',
        '#1a5fb4': 'oklch(0.4923 0.1506 256.36)',
    };

    for (const [typed, written] of Object.entries(expected)) {
        assert.equal(format(parse(typed)), written, typed);
    }
});

test('an OKLCH colour is read in the notations the server takes', () => {
    assert.deepEqual(parse('oklch(0.5 0.1 250)'), { lightness: 0.5, chroma: 0.1, hue: 250 });
    assert.deepEqual(parse(' OKLCH( 50% .1 -110deg ) '), { lightness: 0.5, chroma: 0.1, hue: 250 });
    assert.deepEqual(parse('oklch(1. 0 360)'), { lightness: 1, chroma: 0, hue: 0 });
});

test('anything else is no colour', () => {
    for (const text of ['', 'red', '#ff', '#ff00000', '#gggggg', 'oklch(0.5 0.1)', 'oklch(0.5 0.1 250 / 0.5)', 'oklch(1.1 0 0)', 'oklch(-0.1 0 0)', 'oklch(0.5 -0.1 0)', 'x oklch(0.5 0.1 250)', 'oklch(0.5 0.1 250) x']) {
        assert.equal(parse(text), null, text);
    }
});

test('every colour of sRGB is still one once written, and gives its hexadecimal back within one step', () => {
    for (let red = 0; red <= 255; red += 51) {
        for (let green = 0; green <= 255; green += 51) {
            for (let blue = 0; blue <= 255; blue += 51) {
                const channels = [red, green, blue];
                const hex = `#${channels.map((channel) => channel.toString(16).padStart(2, '0')).join('')}`;
                const written = parse(format(parse(hex)));

                assert.equal(gamut(written), 'srgb', hex);
                assert.equal(toHex(parse(hex)), hex);
                [1, 3, 5].forEach((start, index) => {
                    assert.ok(Math.abs(Number.parseInt(toHex(written).slice(start, start + 2), 16) - channels[index]) <= 1, hex);
                });
            }
        }
    }
});

test('a colour screens cannot show is told from one some of them can', () => {
    assert.equal(gamut(parse('oklch(0.65 0.26 29)')), 'p3');
    assert.equal(gamut(parse('oklch(0.5 0.4 250)')), null);
    assert.equal(toHex(parse('oklch(0.65 0.4 29)')).slice(0, 3), '#ff');
});

test('a hue has the name of its part of the circle', () => {
    const names = ['pink', 'red', 'orange', 'yellow', 'green', 'teal', 'blue', 'purple'];
    const name = (hue) => names[hueIndex(hue)];

    assert.equal(name(parse('#ff0000').hue), 'red');
    assert.equal(name(parse('#ffa500').hue), 'orange');
    assert.equal(name(parse('#ffff00').hue), 'yellow');
    assert.equal(name(parse('#008000').hue), 'green');
    assert.equal(name(parse('#008080').hue), 'teal');
    assert.equal(name(parse('#0000ff').hue), 'blue');
    assert.equal(name(parse('#800080').hue), 'purple');
    assert.equal(name(parse('#ffc0cb').hue), 'pink');
    assert.equal(name(0), 'pink');
    assert.equal(name(359), 'pink');
});
