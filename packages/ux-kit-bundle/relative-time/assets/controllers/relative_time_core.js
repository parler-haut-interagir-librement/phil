// The core of RelativeTime, without Stimulus or the DOM: how far a moment is from another, and the words of it, from
// Intl alone.

const SECOND = 1000;

const UNITS = [
    ['year', 365 * 86400 * SECOND],
    ['month', 30 * 86400 * SECOND],
    ['week', 7 * 86400 * SECOND],
    ['day', 86400 * SECOND],
    ['hour', 3600 * SECOND],
    ['minute', 60 * SECOND],
    ['second', SECOND],
];

/** The longest a timer waits, the words being right to the day beyond it. */
const LONGEST = 3600 * SECOND;

/**
 * What `then` is from `now`, in milliseconds: the number and the unit to write, and how long the words stay right.
 */
export function relative(then, now) {
    const delta = then - now;
    const [unit, size] = UNITS.find(([, length]) => Math.abs(delta) >= length) ?? UNITS[UNITS.length - 1];
    const left = size - (Math.abs(delta) % size);

    return { value: Math.trunc(delta / size), unit, next: Math.max(SECOND, Math.min(LONGEST, left)) };
}

/**
 * The words of `then` from `now` and how long they stay right. Null for a moment that cannot be read, one further than
 * `limit` seconds, or a language Intl refuses: the date of the server then stays.
 */
export function relativeText(then, now, { locale, length = 'long', limit = 0 } = {}) {
    if (Number.isNaN(then) || (limit > 0 && Math.abs(then - now) > limit * SECOND)) {
        return null;
    }

    const { value, unit, next } = relative(then, now);

    try {
        const language = locale ? String(locale).replaceAll('_', '-') : undefined;

        return { text: new Intl.RelativeTimeFormat(language, { numeric: 'auto', style: length }).format(value, unit), next };
    } catch {
        return null;
    }
}
