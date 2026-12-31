// The core of Celebration, without Stimulus or the DOM: what an event asks for, how much of it plays, what is said and how
// long it runs.

import { EFFECTS, rollOf } from './celebration_effects.js';

/** The run of an animation when `duration` is no number, in milliseconds. */
export const DURATION = 2500;

/** The shortest run of an animation, in milliseconds. */
export const SHORTEST = 600;

/**
 * The longest run of an animation, in milliseconds, whatever `duration` asks: under the five seconds beyond which
 * WCAG 2.2.2 (Pause, Stop, Hide) asks for a way to stop a motion that starts by itself.
 */
export const LONGEST = 4000;

/**
 * The choices of a person, read from `data-celebrations` on the element or an ancestor, the root as a rule: every
 * celebration in full, discreet ones, or none drawn; the first by default.
 */
export const PREFERENCES = ['all', 'discreet', 'none'];

/** How much of a celebration a discreet one keeps: a share of its pieces and of its run. */
export const DISCREET = { scale: 0.3, duration: 0.6 };

/** How many celebrations play in full in a session of the browser tab before the next ones get more discreet. */
export const FATIGUE = 3;

/** The fewest of its pieces an effect keeps, whatever the device and the fatigue. */
export const LOWEST_SCALE = 0.2;

/** How long the wave takes to lift and set down each element, in milliseconds. */
export const WAVE_STEP = 600;

/** The longest gap between two elements the wave lifts, in milliseconds. */
export const WAVE_GAP = 120;

/** The most images of the site the shapes fall in. */
export const SHAPES_LIMIT = 8;

/**
 * The patterns of the vibration of each effect that has one of its own, in milliseconds of vibration and of pause in
 * turn; the others vibrate once. Never longer than 600 milliseconds in all.
 */
export const VIBRATIONS = {
    applause: [30, 50, 30, 50, 30, 50, 30],
    fireworks: [40, 460, 40],
    rocket: [200],
};

/** The vibration of an effect without a pattern of its own. */
export const VIBRATION = [60];

/** A duration in milliseconds, kept between `SHORTEST` and `LONGEST`; `DURATION` when it is no number. */
export function bounded(duration) {
    const milliseconds = Number(duration);

    return Number.isFinite(milliseconds) ? Math.min(LONGEST, Math.max(SHORTEST, Math.round(milliseconds))) : DURATION;
}

/** An effect of `EFFECTS`, the first one for any other name. */
export function effect(name) {
    return EFFECTS.includes(name) ? name : EFFECTS[0];
}

/** A choice of `PREFERENCES`, the first one for any other value. */
export function preference(value) {
    return PREFERENCES.includes(value) ? value : PREFERENCES[0];
}

/** The names of custom properties in a list separated by spaces, anything else left out. */
export function tokens(list) {
    return String(list ?? '')
        .split(/\s+/)
        .filter((token) => /^--[A-Za-z0-9_-]+$/.test(token));
}

/**
 * The message, the effect, the focus and the reaction an event asks for: the params of a Stimulus action first, then
 * the `detail` of a DOM event; an empty or missing text is left undefined, for the values of the controller to stand
 * in. The focus is a selector, or an element of the `detail`.
 */
export function optionsOf(event) {
    const detail = null !== event?.detail && 'object' === typeof event?.detail ? event.detail : {};
    const params = null !== event?.params && 'object' === typeof event?.params ? event.params : {};
    const text = (value) => ('string' === typeof value && '' !== value ? value : undefined);
    const element = (value) => (null !== value && 'object' === typeof value && 'function' === typeof value.getBoundingClientRect ? value : undefined);

    return {
        message: text(params.message) ?? text(detail.message),
        effect: text(params.effect) ?? text(detail.effect),
        focus: text(params.focus) ?? element(detail.focus) ?? text(detail.focus),
        reaction: text(params.reaction) ?? text(detail.reaction),
    };
}

/**
 * How much of a celebration plays for a choice and the celebrations already played in the session: a share of its
 * pieces and of its run; null when none is drawn. In full for the first `FATIGUE`, half as many pieces for the next
 * `FATIGUE`, then as discreet as a discreet one.
 */
export function intensity(choice, count) {
    switch (preference(choice)) {
        case 'none':
            return null;
        case 'discreet':
            return DISCREET;
        default:
            if (count < FATIGUE) {
                return { scale: 1, duration: 1 };
            }

            return count < 2 * FATIGUE ? { scale: 0.5, duration: 0.8 } : DISCREET;
    }
}

/**
 * The share of its pieces an effect draws on a device, from what its `navigator` tells: fewer on two or four cores, on
 * a memory of one or two gigabytes, and when the reader asks to save data; `LOWEST_SCALE` at least.
 */
export function budget(device) {
    const cores = Number(device?.hardwareConcurrency);
    const memory = Number(device?.deviceMemory);
    let scale = 1;

    if (Number.isFinite(cores) && cores > 0 && cores <= 4) {
        scale *= cores <= 2 ? 0.4 : 0.7;
    }

    if (Number.isFinite(memory) && memory > 0 && memory <= 2) {
        scale *= memory <= 1 ? 0.5 : 0.7;
    }

    if (true === device?.connection?.saveData) {
        scale *= 0.5;
    }

    return Math.max(LOWEST_SCALE, Math.round(scale * 100) / 100);
}

/**
 * The words said this time among `messages`, texts that are not empty: another one than `last` when there are several,
 * at random, so that a reader does not hear the same words each time; undefined when there is none. A text given twice,
 * its accents composed or not, counts once.
 */
export function varied(messages, last, random = Math.random) {
    const given = (Array.isArray(messages) ? messages : []).filter((message) => 'string' === typeof message && '' !== message);
    const texts = [...new Set(given.map((message) => message.normalize('NFC')))];
    const others = texts.length > 1 ? texts.filter((message) => message !== last?.normalize('NFC')) : texts;

    return 0 === others.length ? undefined : others[Math.min(others.length - 1, Math.floor(random() * others.length))];
}

/** How far apart the wave lifts `count` elements, in milliseconds, for all to be set down within `duration`. */
export function waveGap(count, duration) {
    return count > 1 ? Math.min(WAVE_GAP, Math.max(0, (duration - WAVE_STEP) / (count - 1))) : 0;
}

/** The pattern of the vibration of an effect, for a run of `duration` milliseconds; a drum roll beats until it ends. */
export function vibration(name, duration = DURATION) {
    if ('drum-roll' === name) {
        const beats = Math.max(1, Math.min(6, Math.floor(rollOf(duration) / 400)));

        return [...Array.from({ length: beats }, () => [20, 60]).flat(), 120];
    }

    return VIBRATIONS[name] ?? VIBRATION;
}

/** The addresses of images in a list, texts that are not empty, `limit` at most. */
export function addresses(list, limit = SHAPES_LIMIT) {
    return (Array.isArray(list) ? list : [])
        .filter((address) => 'string' === typeof address && '' !== address.trim())
        .slice(0, limit);
}

/**
 * What a `<turbo-stream action="celebrate">` asks: its message, its effect, its focus and its reaction, from its
 * attributes.
 */
export function streamOptions(stream) {
    const text = (name) => {
        const value = stream?.getAttribute?.(name);

        return 'string' === typeof value && '' !== value ? value : undefined;
    };

    return { message: text('message'), effect: text('effect'), focus: text('focus'), reaction: text('reaction') };
}
