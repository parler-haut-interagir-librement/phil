// The core of Tabs, without Stimulus or the DOM: the tab a key moves to.

/**
 * The tab a key moves to from `index` among `count` tabs: the next and previous ones wrapping around, the side arrows
 * mirrored when the page reads right to left, the up and down arrows only for a vertical list, Home and End the first
 * and the last; `null` for any other key.
 */
export function moved(key, index, count, { rtl = false, vertical = false } = {}) {
    const next = (index + 1) % count;
    const previous = (index - 1 + count) % count;

    switch (key) {
        case 'ArrowRight':
            return vertical ? null : rtl ? previous : next;
        case 'ArrowLeft':
            return vertical ? null : rtl ? next : previous;
        case 'ArrowDown':
            return vertical ? next : null;
        case 'ArrowUp':
            return vertical ? previous : null;
        case 'Home':
            return 0;
        case 'End':
            return count - 1;
        default:
            return null;
    }
}
