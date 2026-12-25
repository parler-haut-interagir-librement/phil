// The core of DatePicker, without Stimulus or the DOM: days as times at midnight UTC, the weeks of a month, where a key
// moves, the bounds and the range.

const DAY = 86400000;
export const WEEK = 7;
const CELLS = 42;

/** A date as `YYYY-MM-DD`, from a time of day at midnight UTC: no shift of the clock ever moves a day. */
export const iso = (time) => new Date(time).toISOString().slice(0, 10);

/** The time at midnight UTC of a `YYYY-MM-DD`; null for anything else, a day the calendar does not have included. */
export function parse(text) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(text ?? '')) {
        return null;
    }

    const time = Date.parse(`${text}T00:00:00Z`);

    // V8 reads February 30 as March 2: a day that comes back another was never one.
    return Number.isNaN(time) || iso(time) !== text ? null : time;
}

/** The six weeks a month is shown on, as times, starting on `firstDay` (0 for Sunday). */
export function weeks(time, firstDay) {
    const date = new Date(time);
    const first = Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1);
    const back = (new Date(first).getUTCDay() - firstDay + WEEK) % WEEK;
    const start = first - back * DAY;
    const rows = [];

    for (let cell = 0; cell < CELLS; cell += WEEK) {
        rows.push(Array.from({ length: WEEK }, (_, day) => start + (cell + day) * DAY));
    }

    return rows;
}

/** The first day of the month of a time. */
export const monthOf = (time) => {
    const date = new Date(time);

    return Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1);
};

/**
 * The first month shown so that a time stays in view: `first` kept while the time is within its `count` months, moved
 * otherwise just enough to bring it back, on the left when it went before, on the right when it went past.
 */
export function shownFrom(first, time, count) {
    const month = monthOf(time);

    if (month < first) {
        return month;
    }

    return month > addMonths(first, count - 1) ? addMonths(month, 1 - count) : first;
}

/**
 * The range from a start and an end, in order: the earlier is the start whichever was chosen first; null without a
 * start.
 */
export function ordered(start, end) {
    if (start === null) {
        return null;
    }

    if (end === null) {
        return { start, end: start };
    }

    return start > end ? { start: end, end: start } : { start, end };
}

/** The same day some months away, or the last of its month when that month is shorter. */
export function addMonths(time, count) {
    const date = new Date(time);
    const last = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + count + 1, 0)).getUTCDate();

    return Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + count, Math.min(date.getUTCDate(), last));
}

/**
 * The day a key moves to from `focused`: by day and by week, the side arrows mirrored right to left, to the ends of the
 * week that starts on `firstDay`, by month, by year with Shift; null for any other key.
 */
export function destination(key, focused, { firstDay = 0, rtl = false, shift = false } = {}) {
    const weekday = (new Date(focused).getUTCDay() - firstDay + WEEK) % WEEK;

    switch (key) {
        case 'ArrowLeft':
            return focused + (rtl ? DAY : -DAY);
        case 'ArrowRight':
            return focused + (rtl ? -DAY : DAY);
        case 'ArrowUp':
            return focused - WEEK * DAY;
        case 'ArrowDown':
            return focused + WEEK * DAY;
        case 'Home':
            return focused - weekday * DAY;
        case 'End':
            return focused + (WEEK - 1 - weekday) * DAY;
        case 'PageUp':
            return addMonths(focused, shift ? -12 : -1);
        case 'PageDown':
            return addMonths(focused, shift ? 12 : 1);
        default:
            return null;
    }
}

/** A day brought back within the bounds, each null when there is none. */
export function clamp(time, { min = null, max = null } = {}) {
    return Math.min(Math.max(time, min ?? Number.NEGATIVE_INFINITY), max ?? Number.POSITIVE_INFINITY);
}

/** Whether a day may be chosen, within the bounds. */
export function allowed(time, { min = null, max = null } = {}) {
    return (min === null || time >= min) && (max === null || time <= max);
}

/** Where a day stands in a range: `start`, `end`, `within`, or null out of it. */
export function edge(time, range) {
    if (range === null || time < range.start || time > range.end) {
        return null;
    }

    if (time === range.start) {
        return 'start';
    }

    return time === range.end ? 'end' : 'within';
}
