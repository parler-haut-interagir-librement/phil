// The core of BeforeAfter, without Stimulus or the DOM: where the cut stands.

/** The cut as a length of the stylesheet, from the value of the slider. */
export function position(value) {
    return `${value}%`;
}
