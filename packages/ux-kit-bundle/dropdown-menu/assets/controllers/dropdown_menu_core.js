// The core of DropdownMenu, without Stimulus or the DOM: what a key does in a menu, from the number of its items and their
// names, so that any menu may take it.

/** How long the letters typed in a row add up, in milliseconds. */
export const TYPEAHEAD = 500;

/**
 * What a key asks for in a menu: `next`, `previous`, `first` and `last` move, `open` and `close` are the side arrows for
 * a sub-menu, mirrored right to left, and Escape closes one too, `choose` is Enter or the Space bar, `leave` Tab,
 * `search` a letter without a modifier; null for any other key.
 */
export function action({ key, ctrlKey = false, metaKey = false, altKey = false }, { rtl = false } = {}) {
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
        case 'Escape':
            return 'close';
        case 'Enter':
        case ' ':
            return 'choose';
        case 'Tab':
            return 'leave';
        default:
            return key.length === 1 && !ctrlKey && !metaKey && !altKey ? 'search' : null;
    }
}

/**
 * The item a move leads to from `index` among `count`, going around; from -1, no item, the next is the first and the
 * previous the last. -1 for an empty menu.
 */
export function moved(asked, index, count) {
    if (count === 0) {
        return -1;
    }

    switch (asked) {
        case 'next':
            return (index + 1) % count;
        case 'previous':
            return index <= 0 ? count - 1 : index - 1;
        case 'first':
            return 0;
        case 'last':
            return count - 1;
        default:
            return -1;
    }
}

/** The first item of the menu whose name starts with the letters `typed`; -1 for none. */
export function found(names, typed) {
    return names.findIndex((name) => name.trim().toLocaleLowerCase().startsWith(typed));
}
