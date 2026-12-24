// The core of Preview, without Stimulus or the DOM: the width of a panel resized by the keys or by dragging. It knows
// nothing of what the panel holds, so that another splitter may take it.

/** The narrowest width offered, that of a small phone and of a page enlarged to 400% (WCAG 1.4.10). */
export const LEAST = 320;

const STEP = 16;

/** The bounds of the width: a container narrower than the least one gives it whole. */
export function bounds(available, least = LEAST) {
    return { min: Math.min(least, available), max: available };
}

export function clamp(width, { min, max }) {
    return Math.round(Math.max(min, Math.min(max, width)));
}

/** The width after a key, or `null` for a key that does nothing. The panel lies at the start of the line. */
export function widthAfter(key, width, { min, max }, { rtl = false, shift = false } = {}) {
    const step = shift ? STEP * 4 : STEP;

    switch (key) {
        case 'ArrowRight':
            return clamp(width + (rtl ? -step : step), { min, max });
        case 'ArrowLeft':
            return clamp(width + (rtl ? step : -step), { min, max });
        case 'Home':
            return min;
        case 'End':
            return max;
        default:
            return null;
    }
}

/** The width once the pointer went from `start` to `at`, both across the screen. */
export function widthDragged(width, start, at, limits, rtl = false) {
    return clamp(width + (rtl ? start - at : at - start), limits);
}
