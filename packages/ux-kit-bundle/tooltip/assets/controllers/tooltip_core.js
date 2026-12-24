// The core of Tooltip, without Stimulus or the DOM: how long it stays, and the key that dismisses it.

/** How long the tooltip stays once the pointer left, so that it can reach the tooltip (WCAG 1.4.13). */
export const GRACE = 100;

/** Whether a key pressed anywhere in the page takes the tooltip away (WCAG 1.4.13). */
export function dismisses(key) {
    return key === 'Escape';
}
