// The core of Tree, without Stimulus or the DOM: what a key does, and the item a search leads to.

/** How long the letters of a search at the keyboard add up, in milliseconds. */
export const TYPING = 500;

/**
 * What a key asks for: `next`, `previous`, `first` and `last` move, `open` and `close` are the side arrows, mirrored
 * right to left, `choose` is Enter or the Space bar, `search` a letter; null for any other key.
 */
export function action(key, { rtl = false } = {}) {
    switch (key) {
        case 'ArrowDown':
            return 'next';
        case 'ArrowUp':
            return 'previous';
        case 'Home':
            return 'first';
        case 'End':
            return 'last';
        case 'ArrowRight':
            return rtl ? 'close' : 'open';
        case 'ArrowLeft':
            return rtl ? 'open' : 'close';
        case 'Enter':
        case ' ':
            return 'choose';
        default:
            return key.length === 1 ? 'search' : null;
    }
}

/** The item a move leads to from `index` among the `count` visible ones; -1 at the ends, which a tree does not wrap. */
export function moved(asked, index, count) {
    const target = { next: index + 1, previous: index - 1, first: 0, last: count - 1 }[asked] ?? -1;

    return target >= 0 && target < count ? target : -1;
}

/** The first item after `index`, going around, whose name starts with the letters `typed`; -1 for none. */
export function found(names, typed, index) {
    const order = names.map((_, position) => (index + 1 + position) % names.length);

    return order.find((position) => names[position].trim().toLowerCase().startsWith(typed)) ?? -1;
}
