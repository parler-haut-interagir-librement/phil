// The core of Podium, without Stimulus or the DOM: the order and the times of the places.

/** How long a place takes to rise on its step, and how long after the one before it starts, in milliseconds. */
export const RISE = 600;
export const STAGGER = 300;

/** The places rise from the third to the first: the winner last. */
export const ORDER = [3, 2, 1];

/** How long the places of a podium take to stand on their steps, the last one included, in milliseconds. */
export function lasting(count) {
    const places = Math.max(1, Math.min(ORDER.length, Number(count) || 0));

    return RISE + STAGGER * (places - 1);
}
