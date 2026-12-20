import assert from 'node:assert/strict';
import { test } from 'node:test';
import TimeController from '../../time/assets/controllers/time_controller.js';
import { browserZone, knownLocale, localText } from '../../time/assets/controllers/time_core.js';
import { FakeElement, stimulate } from './fake.mjs';

// 19:30 in UTC: 14:30 in Toronto, the next day in Kiritimati.
const MOMENT = new Date('2026-12-20T19:30:00Z');
const LABEL = '{time} (votre heure, {zone})';

test('time core: the date and the time in the zone, the zone named inside the label', () => {
    assert.equal(
        localText(MOMENT, { zone: 'America/Toronto', locale: 'fr', dateStyle: 'long', timeStyle: 'short', label: LABEL }),
        '20 décembre 2026 à 14:30 (votre heure, UTC−5)',
    );
    assert.equal(
        localText(MOMENT, { zone: 'Pacific/Kiritimati', locale: 'fr', dateStyle: 'long', timeStyle: 'short', label: LABEL }),
        '21 décembre 2026 à 09:30 (votre heure, UTC+14)',
    );
});

test('time core: the long name of the zone, and the language given as the server writes it', () => {
    assert.equal(
        localText(MOMENT, { zone: 'America/Toronto', locale: 'fr_CA', dateStyle: 'none', timeStyle: 'short', zoneStyle: 'long', label: LABEL }),
        '14 h 30 (votre heure, heure normale de l’Est)',
    );
});

test('time core: a date alone names no zone, and moves with it', () => {
    assert.equal(localText(MOMENT, { zone: 'America/Toronto', locale: 'fr', dateStyle: 'long', label: LABEL }), '20 décembre 2026');
    assert.equal(localText(MOMENT, { zone: 'Pacific/Kiritimati', locale: 'fr', dateStyle: 'long', label: LABEL }), '21 décembre 2026');
});

test('time core: both styles left out keep the date, as on the server', () => {
    assert.equal(localText(MOMENT, { zone: 'UTC', locale: 'fr', dateStyle: 'none', timeStyle: 'none' }), '20 déc. 2026');
});

test('time core: without a label, the zone between brackets and no word of its own', () => {
    assert.equal(localText(MOMENT, { zone: 'UTC', locale: 'fr', dateStyle: 'none', timeStyle: 'short' }), '19:30 (TU)');
});

test('time core: a label is taken as text, never as a pattern of replace', () => {
    assert.equal(
        localText(MOMENT, { zone: 'UTC', locale: 'fr', dateStyle: 'none', timeStyle: 'short', label: '$& {time} $1 {zone}' }),
        '$& 19:30 $1 TU',
    );
});

test('time core: nothing for what it cannot write, so the server’s words stay', () => {
    assert.equal(localText(new Date('not a date'), { zone: 'UTC', locale: 'fr' }), null);
    assert.equal(localText('2026-12-20', { zone: 'UTC', locale: 'fr' }), null);
    assert.equal(localText(MOMENT, { zone: null, locale: 'fr' }), null);
    assert.equal(localText(MOMENT, { zone: 'Mars/Olympus_Mons', locale: 'fr' }), null);
});

test('time core: a language Intl does not know falls back to the browser’s', () => {
    assert.equal(knownLocale('fr_CA'), 'fr-CA');
    assert.equal(knownLocale(''), undefined);
    assert.equal(knownLocale('not a tag!'), undefined);
    assert.equal(typeof localText(MOMENT, { zone: 'UTC', locale: 'not a tag!' }), 'string');
});

test('time core: the zone of the browser', () => {
    assert.equal(typeof browserZone(), 'string');
});

const time = (attributes, values = {}) => {
    globalThis.document = { documentElement: { lang: 'fr' } };
    const element = new FakeElement({ attributes });
    element.textContent = 'server';

    return stimulate(TimeController, {
        element,
        values: { locale: '', dateStyle: 'long', timeStyle: 'short', zoneStyle: 'short', label: LABEL, ...values },
    });
};

test('time controller: writes the moment again in the zone of the browser, in the language of the page', () => {
    const controller = time({ datetime: '2026-12-20T14:30:00-05:00' });
    controller.connect();

    assert.equal(
        controller.element.textContent,
        localText(MOMENT, { zone: browserZone(), locale: 'fr', dateStyle: 'long', timeStyle: 'short', label: LABEL }),
    );
    assert.match(controller.element.textContent, /votre heure/);
});

test('time controller: its own language before the page’s', () => {
    const controller = time({ datetime: '2026-12-20T14:30:00-05:00' }, { locale: 'en', label: '{time} (your time, {zone})' });
    controller.connect();

    assert.match(controller.element.textContent, /December 20, 2026/);
});

test('time controller: leaves the server’s words for a moment it cannot read', () => {
    const controller = time({ datetime: 'garbage' });
    controller.connect();

    assert.equal(controller.element.textContent, 'server');
});
