// What the gallery viewer computes from a key or a swipe: the photo to show next. Kept apart from the controller so
// that Node's test runner can check it.

/** The shortest swipe, in CSS pixels, that turns to another photo. */
export const SWIPE = 50;

/**
 * The index of the photo a key shows, or null when the key moves nothing: the arrows go to the photo before or after
 * in reading order — the left arrow goes forward in a right-to-left page —, Home and End to the first and the last.
 * The viewer stops at either end rather than wrap around, which would hide where the gallery ends.
 *
 * @param {string} key
 * @param {number} index
 * @param {number} total
 * @param {boolean} rtl
 * @returns {number|null}
 */
export function stepFrom(key, index, total, rtl = false) {
    const forward = rtl ? 'ArrowLeft' : 'ArrowRight';
    const backward = rtl ? 'ArrowRight' : 'ArrowLeft';
    const target = { [forward]: index + 1, [backward]: index - 1, Home: 0, End: total - 1 }[key];

    return undefined === target || target < 0 || target >= total || target === index ? null : target;
}

/**
 * The direction a swipe turns: 1 to the next photo, -1 to the one before, 0 when the finger moved too little, or more
 * up or down than across, as when it scrolls or pinches. A swipe to the left shows the next photo, to the right in a
 * right-to-left page.
 *
 * @param {number} dx
 * @param {number} dy
 * @param {boolean} rtl
 * @returns {-1|0|1}
 */
export function swipeStep(dx, dy, rtl = false) {
    if (Math.abs(dx) < SWIPE || Math.abs(dx) <= Math.abs(dy)) {
        return 0;
    }

    const next = dx < 0 ? 1 : -1;

    return rtl ? -next : next;
}

/**
 * The text that says which photo is shown: `{position}` and `{total}` replaced, the position counted from 1.
 *
 * @param {string} template
 * @param {number} index
 * @param {number} total
 * @returns {string}
 */
export function positionText(template, index, total) {
    return template.replaceAll('{position}', String(index + 1)).replaceAll('{total}', String(total));
}
