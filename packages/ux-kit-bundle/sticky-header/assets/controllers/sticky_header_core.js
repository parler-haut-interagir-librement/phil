// The core of StickyHeader, without Stimulus or the DOM: when a scroll hides the header.

export const SIZE = '--phil-sticky-header-size';

/** Whether the header is hidden after a scroll from `last` to `y`, given its height and the threshold. */
export function hiddenAfter({ y, last, height, threshold, hidden }) {
    if (y <= height) {
        return false;
    }

    if (y - last > threshold) {
        return true;
    }

    if (last - y > threshold) {
        return false;
    }

    return hidden;
}
