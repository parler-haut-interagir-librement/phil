// The core of ScratchCard, without Stimulus or the DOM: what a stroke scratches away, the share that reveals the prize,
// the words said.

/** The radius of what a stroke scratches away, in pixels. */
export const RADIUS = 18;

/** The grid the share scratched away is counted on: so many columns by so many rows of the cover. */
export const COLUMNS = 12;
export const ROWS = 8;

/** The share of the cover that reveals the prize when `threshold` is no number, and its bounds, in percent. */
export const THRESHOLD = 50;
export const LOWEST = 10;
export const HIGHEST = 90;

/** The share of the cover, from 0.1 to 0.9, that reveals the prize, from a threshold in percent. */
export function share(threshold) {
    const percent = Number(threshold);

    return (Number.isFinite(percent) ? Math.min(HIGHEST, Math.max(LOWEST, percent)) : THRESHOLD) / 100;
}

/**
 * The cells of the grid of a cover of `width` by `height` whose centre lies under a stroke at `x`, `y`, in pixels of
 * the cover, each by its index, row after row; none outside the cover.
 */
export function cellsUnder(x, y, radius, width, height, columns = COLUMNS, rows = ROWS) {
    const cells = [];

    if (!(width > 0 && height > 0) || !Number.isFinite(x) || !Number.isFinite(y)) {
        return cells;
    }

    const cellWidth = width / columns;
    const cellHeight = height / rows;

    for (let row = 0; row < rows; row++) {
        for (let column = 0; column < columns; column++) {
            const dx = (column + 0.5) * cellWidth - x;
            const dy = (row + 0.5) * cellHeight - y;

            if (dx * dx + dy * dy <= radius * radius) {
                cells.push(row * columns + column);
            }
        }
    }

    return cells;
}

/** A text as a screen reader says it: its runs of white space as one space, trimmed. */
export function spoken(text) {
    return String(text ?? '')
        .replace(/\s+/g, ' ')
        .trim();
}
