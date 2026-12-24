// The core of a toolbar, without Stimulus or the DOM: the control a key moves to, and the one that keeps the Tab stop
// (WAI-ARIA APG, toolbar). The recipe Toolbar will take it; until then an editor may.

/** The index within `count` controls, when one was taken away; -1 for an empty toolbar. */
export function kept(index, count) {
    return Math.min(Math.max(index, 0), count - 1);
}

/**
 * The control a key moves to from `index` among `count`, stopping at the ends: the arrows of the orientation, the side
 * ones mirrored right to left, Home and End; null for any other key and for an empty toolbar.
 */
export function moved(key, index, count, { vertical = false, rtl = false } = {}) {
    if (count === 0) {
        return null;
    }

    const steps = vertical ? { ArrowDown: 1, ArrowUp: -1 } : { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 };

    if (key === 'Home') {
        return 0;
    }

    if (key === 'End') {
        return count - 1;
    }

    return Object.hasOwn(steps, key) ? kept(index + steps[key], count) : null;
}
