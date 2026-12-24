// The core of AnimatedHeadline, without Stimulus or the DOM: the order of the words and the times of a run.

/**
 * The longest run, in milliseconds, of motion that starts by itself without a way to pause it: WCAG 2.2.2 (Pause,
 * Stop, Hide) asks for one beyond five seconds, so a headline played through once ends within this budget.
 */
export const BUDGET = 4800;

/**
 * The word after `index` among `count`, back to the first after the last; null when there is none to show.
 */
export function next(index, count) {
    return count < 2 ? null : (index + 1) % count;
}

/**
 * The rest and move times of a run: as given when it cycles, its pause button at hand; otherwise both scaled down so
 * that the entrance, then a rest, a close and an open per word back to the first, fit within `budget`.
 */
export function timing(count, pause, duration, cycles, budget = BUDGET) {
    if (cycles) {
        return { pause, duration };
    }

    const moves = count < 2 ? 0 : count;
    const total = (1 + 2 * moves) * duration + moves * pause;
    const scale = total > budget ? budget / total : 1;

    return { pause: Math.floor(pause * scale), duration: Math.floor(duration * scale) };
}
