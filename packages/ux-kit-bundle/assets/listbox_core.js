// The core of a list box with a single choice, without Stimulus or the DOM: what a key does and the option it leads to.
// The recipe Listbox will take it; until then an editor or a menu of suggestions may.

/**
 * What a key asks for: `next`, `previous`, `first` and `last` move, `choose` is Enter or Tab, `close` Escape; null for
 * any other key, which stays with the field when the list belongs to one.
 */
export function action(key) {
    switch (key) {
        case 'ArrowDown':
            return 'next';
        case 'ArrowUp':
            return 'previous';
        case 'Home':
            return 'first';
        case 'End':
            return 'last';
        case 'Enter':
        case 'Tab':
            return 'choose';
        case 'Escape':
            return 'close';
        default:
            return null;
    }
}

/**
 * The option a move leads to from `index` among `count`, going around; from -1, no option, the next is the first and
 * the previous the last. -1 for an empty list; `index`, within the list, for an action that does not move.
 */
export function moved(asked, index, count) {
    if (count === 0) {
        return -1;
    }

    switch (asked) {
        case 'next':
            return index >= count - 1 ? 0 : index + 1;
        case 'previous':
            return index <= 0 || index >= count ? count - 1 : index - 1;
        case 'first':
            return 0;
        case 'last':
            return count - 1;
        default:
            return Math.min(index, count - 1);
    }
}
